<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Patient <-> doctor messaging. Messages live in the database; the apps poll for new ones and are nudged by a push.
 *
 * Who may chat: exactly one doctor and one patient who have an appointment together that is confirmed, in progress, or
 * completed within the last {@see FOLLOW_UP_DAYS} days (so a patient can ask a follow-up question). Held-but-unpaid,
 * cancelled, expired and rescheduled-away appointments give no access. Admins have no access to message content.
 */
class ChatService
{
    /** After a consultation is completed the pair can still message for this many days. */
    public const FOLLOW_UP_DAYS = 14;

    public const MAX_LENGTH = 2000;

    public function __construct(private readonly Notifier $notifier) {}

    /** Does an appointment between these two currently allow messaging? */
    public function canChat(User $doctor, User $patient): bool
    {
        if (! $doctor->isDoctor() || ! $patient->isPatient() || ! $doctor->isActive() || ! $patient->isActive()) {
            return false;
        }

        return Appointment::query()->where('doctor_id', $doctor->id)->where('patient_id', $patient->id)
            ->where(fn ($q) => $q
                ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::InProgress->value])
                ->orWhere(fn ($c) => $c->where('status', AppointmentStatus::Completed->value)->where('completed_at', '>=', now()->subDays(self::FOLLOW_UP_DAYS))))
            ->exists();
    }

    /** The conversation for this pair, created on first use. Throws when no appointment allows it. */
    public function open(User $me, User $other): Conversation
    {
        [$doctor, $patient] = $me->isDoctor() ? [$me, $other] : [$other, $me];

        $existing = Conversation::where('doctor_id', $doctor->id)->where('patient_id', $patient->id)->first();
        if ($existing && ! $this->canChat($doctor, $patient)) {
            return $existing; // history stays readable; sending is checked separately
        }
        if (! $existing && ! $this->canChat($doctor, $patient)) {
            throw new BookingRuleException('chat_not_allowed', 'You can message a doctor once you have a confirmed appointment with them.', 403);
        }

        return $existing ?? Conversation::firstOrCreate(
            ['doctor_id' => $doctor->id, 'patient_id' => $patient->id],
            ['hospital_id' => $doctor->hospital_id],
        );
    }

    public function canSend(Conversation $c): bool
    {
        return $this->canChat($c->doctor, $c->patient);
    }

    /** @return Collection<int, Conversation> the user's conversations, newest activity first */
    public function conversationsFor(User $me): Collection
    {
        $column = $me->isDoctor() ? 'doctor_id' : 'patient_id';

        return Conversation::query()->where($column, $me->id)->whereNotNull('last_message_at')
            ->with(['doctor.doctorProfile', 'patient'])->orderByDesc('last_message_at')->get();
    }

    public function unreadIn(Conversation $c, User $me): int
    {
        return $c->messages()->where('sender_id', '!=', $me->id)->whereNull('read_at')->count();
    }

    public function totalUnread(User $me): int
    {
        $column = $me->isDoctor() ? 'doctor_id' : 'patient_id';

        return ChatMessage::query()->whereIn('conversation_id', Conversation::where($column, $me->id)->select('id'))
            ->where('sender_id', '!=', $me->id)->whereNull('read_at')->count();
    }

    /**
     * Stores a message. A retry carrying the same client_id returns the original instead of duplicating it.
     */
    public function send(Conversation $c, User $sender, string $body, ?string $clientId = null): ChatMessage
    {
        if (! $c->includes($sender)) {
            throw new BookingRuleException('forbidden', 'This conversation is not yours.', 403);
        }
        if (! $this->canSend($c)) {
            throw new BookingRuleException('chat_closed', 'Messaging is closed because there is no active appointment with this person.', 403);
        }

        $body = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $body) ?? '');
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw new BookingRuleException('invalid_message', 'A message must be between 1 and '.self::MAX_LENGTH.' characters.', 422);
        }

        try {
            $message = DB::transaction(function () use ($c, $sender, $body, $clientId) {
                $message = $c->messages()->create(['sender_id' => $sender->id, 'body' => $body, 'client_id' => $clientId]);
                $c->forceFill(['last_message_at' => $message->created_at])->save();

                return $message;
            });
        } catch (QueryException $e) {
            if ($clientId && ($existing = ChatMessage::where('sender_id', $sender->id)->where('client_id', $clientId)->first())) {
                return $existing;
            }
            throw $e;
        }

        $this->notifyRecipient($c, $sender);

        return $message;
    }

    /** Marks everything the other person sent as read. Returns how many were newly read. */
    public function markRead(Conversation $c, User $me): int
    {
        return $c->messages()->where('sender_id', '!=', $me->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * Messages oldest-first. `before` pages back through history, `after` fetches what arrived since the last poll.
     *
     * @return Collection<int, ChatMessage>
     */
    public function messages(Conversation $c, ?int $before = null, ?int $after = null, int $limit = 40): Collection
    {
        $q = $c->messages()->orderByDesc('id');
        if ($after !== null) {
            return $c->messages()->where('id', '>', $after)->orderBy('id')->limit(100)->get();
        }
        if ($before !== null) {
            $q->where('id', '<', $before);
        }

        return $q->limit($limit)->get()->reverse()->values();
    }

    /**
     * Why this person should not be pinged right now, or null when a push is fine: they muted everything, they muted this
     * conversation, or (a doctor) they are in a consultation at this moment. The message is stored and counted as unread
     * either way: muting only silences the push, and the sender can always write.
     */
    public function quietReason(Conversation $c, User $recipient): ?string
    {
        if ($recipient->isDoctor()) {
            if ($recipient->doctorProfile?->messages_muted) {
                return 'muted_all';
            }
            if ($c->doctor_muted) {
                return 'muted_conversation';
            }
            if ($this->inConsultation($recipient)) {
                return 'in_consultation';
            }

            return null;
        }

        return $c->patient_muted ? 'muted_conversation' : null;
    }

    /** True while the doctor is in a video consultation (joined and not left) or has one marked in progress that has not run out. */
    public function inConsultation(User $doctor): bool
    {
        $live = \App\Models\VideoSession::query()
            ->whereNotNull('doctor_joined_at')->whereNull('ended_at')->whereNull('doctor_left_at')
            ->where('updated_at', '>=', now()->subHours(3))
            ->whereHas('appointment', fn ($q) => $q->where('doctor_id', $doctor->id))
            ->exists();

        return $live || Appointment::query()->where('doctor_id', $doctor->id)
            ->where('status', AppointmentStatus::InProgress->value)->where('ends_at', '>=', now())->exists();
    }

    public function setConversationMuted(Conversation $c, User $me, bool $muted): Conversation
    {
        if (! $c->includes($me)) {
            throw new BookingRuleException('forbidden', 'This conversation is not yours.', 403);
        }
        $c->forceFill([$me->isDoctor() ? 'doctor_muted' : 'patient_muted' => $muted])->save();

        return $c;
    }

    public function isMutedFor(Conversation $c, User $me): bool
    {
        return (bool) ($me->isDoctor() ? $c->doctor_muted : $c->patient_muted);
    }

    /** Push only (never an in-app notification row per message), generic wording, one push per conversation per minute. */
    private function notifyRecipient(Conversation $c, User $sender): void
    {
        $recipient = $c->otherParty($sender);
        if ($this->quietReason($c, $recipient) !== null) {
            return;
        }
        $name = $sender->isDoctor() ? ($sender->doctorProfile?->displayName() ?? $sender->name) : $sender->name;

        $this->notifier->send($recipient, 'chat_message', 'New message', "{$name} sent you a message.",
            ['route' => $recipient->isDoctor() ? "/doctor/chat/{$c->id}" : "/patient/chat/{$c->id}", 'conversation_id' => $c->id],
            "chat:{$c->id}", 1, pushOnly: true);
    }
}
