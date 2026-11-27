<?php

namespace App\Services;

use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customer support for patients and doctors: a conversation (usually about one appointment) between the person and the
 * platform's support staff (admins). Everything is stored in the database; nobody but the requester and an admin who may see
 * the hospital's appointments can read a conversation.
 *
 * Statuses: open -> in_progress / waiting_for_user -> resolved -> closed. A staff reply asks the user for the next move
 * ("waiting for user"); a user reply puts it back in the staff queue ("open"); a resolved request reopens when the user
 * writes again; a closed one is final.
 */
class SupportService
{
    public const MAX_LENGTH = 2000;

    public function __construct(private readonly Notifier $notifier) {}

    // --- requester side -------------------------------------------------------------------------------------

    /**
     * Opens a request, or (same person, same appointment, same category, still active) adds the message to the one that is
     * already open, so a user who taps Support twice does not create two tickets.
     *
     * @return array{request: SupportRequest, created: bool}
     */
    public function open(User $requester, string $category, string $message, ?int $appointmentId = null): array
    {
        if (! $requester->isPatient() && ! $requester->isDoctor()) {
            throw new BookingRuleException('forbidden', 'Only patients and doctors can contact support from here.', 403);
        }
        if (! array_key_exists($category, SupportRequest::CATEGORIES)) {
            throw new BookingRuleException('invalid_category', 'Please choose what you need help with.');
        }
        $message = $this->cleanBody($message);

        $appointment = null;
        if ($appointmentId) {
            // Only the person's own appointment: anything else is reported exactly like an id that does not exist.
            $appointment = Appointment::query()->forParticipant($requester)->find($appointmentId);
            if (! $appointment) {
                throw new BookingRuleException('appointment_not_found', 'Choose one of your own appointments.', 422);
            }
        }

        $existing = SupportRequest::query()->where('requester_id', $requester->id)
            ->where('appointment_id', $appointment?->id)->where('category', $category)
            ->whereIn('status', [SupportRequest::OPEN, SupportRequest::IN_PROGRESS, SupportRequest::WAITING])->latest('id')->first();
        if ($existing) {
            $this->reply($existing, $requester, $message);

            return ['request' => $existing->fresh(), 'created' => false];
        }

        $request = DB::transaction(function () use ($requester, $category, $message, $appointment) {
            $request = SupportRequest::create([
                'reference' => $this->newReference(),
                'requester_id' => $requester->id,
                'requester_role' => $requester->role->value,
                'appointment_id' => $appointment?->id,
                'hospital_id' => $appointment?->hospital_id ?? $requester->hospital_id,
                'category' => $category,
                'subject' => Str::limit(SupportRequest::CATEGORIES[$category].($appointment ? ' · '.$appointment->reference : ''), 150, ''),
                'status' => SupportRequest::OPEN,
                'last_message_at' => now(),
                'requester_read_at' => now(),
            ]);
            $request->messages()->create(['sender_id' => $requester->id, 'sender_type' => SupportMessage::REQUESTER, 'body' => $message, 'created_at' => now()]);

            return $request;
        });

        $this->notifyStaff($request, $requester, 'support_new', 'New support request', $this->who($requester).' needs help: '.$request->categoryLabel().($appointment ? " ({$appointment->reference})" : '').'.', "new:{$request->id}");

        return ['request' => $request, 'created' => true];
    }

    /** A message from the requester or from staff, with the status and notification rules above. */
    public function reply(SupportRequest $request, User $sender, string $body): SupportMessage
    {
        $isStaff = $sender->isAdmin();
        if (! $isStaff && $sender->id !== $request->requester_id) {
            throw new BookingRuleException('forbidden', 'You are not part of this conversation.', 403);
        }
        if ($request->status === SupportRequest::CLOSED) {
            throw new BookingRuleException('request_closed', 'This request is closed. Please open a new one.', 409);
        }
        $body = $this->cleanBody($body);

        $message = DB::transaction(function () use ($request, $sender, $body, $isStaff) {
            $message = $request->messages()->create([
                'sender_id' => $sender->id,
                'sender_type' => $isStaff ? SupportMessage::STAFF : SupportMessage::REQUESTER,
                'body' => $body,
                'created_at' => now(),
            ]);

            $updates = ['last_message_at' => now()];
            if ($isStaff) {
                $updates['staff_read_at'] = now();
                $updates['assigned_to'] = $request->assigned_to ?? $sender->id;
                if (in_array($request->status, [SupportRequest::OPEN, SupportRequest::IN_PROGRESS], true)) {
                    $updates['status'] = SupportRequest::WAITING;
                }
            } else {
                $updates['requester_read_at'] = now();
                // The user answered: it is the staff's turn again (and a resolved request is live again).
                if (in_array($request->status, [SupportRequest::WAITING, SupportRequest::RESOLVED], true)) {
                    $updates['status'] = SupportRequest::OPEN;
                    $updates['resolved_at'] = null;
                }
            }
            $request->forceFill($updates)->save();

            return $message;
        });

        if ($isStaff) {
            $this->notifyRequester($request, 'support_reply', 'Support replied', Str::limit($body, 140),
                ['Reply to your support request '.$request->reference, "Support replied:\n".$body], "msg:{$message->id}");
        } else {
            $this->notifyStaff($request, $sender, 'support_message', 'New support message', $this->who($sender).' replied on '.$request->reference.'.', "msg:{$message->id}");
        }

        return $message;
    }

    // --- staff side -----------------------------------------------------------------------------------------

    public function setStatus(SupportRequest $request, User $admin, string $status, ?string $note = null): SupportRequest
    {
        $this->assertStaff($admin);
        if (! array_key_exists($status, SupportRequest::STATUSES)) {
            throw new BookingRuleException('invalid_status', 'Unknown status.');
        }
        if ($request->status === $status) {
            return $request;
        }
        $old = $request->status;

        DB::transaction(function () use ($request, $admin, $status, $note, $old) {
            $request->forceFill([
                'status' => $status,
                'resolved_at' => in_array($status, [SupportRequest::RESOLVED, SupportRequest::CLOSED], true) ? ($request->resolved_at ?? now()) : null,
                'staff_read_at' => now(),
                'last_message_at' => now(),
            ])->save();

            $label = SupportRequest::STATUSES[$status];
            $request->messages()->create(['sender_id' => $admin->id, 'sender_type' => SupportMessage::SYSTEM,
                'body' => "{$admin->name} changed the status to {$label}.".($note ? "\n".$this->cleanBody($note) : ''), 'created_at' => now()]);
        });

        $label = SupportRequest::STATUSES[$status];
        $this->notifyRequester($request, 'support_status', 'Support request '.strtolower($label), "Your request {$request->reference} is now {$label}.",
            ["Your support request {$request->reference} is now {$label}"], "status:{$status}:{$request->fresh()->updated_at->timestamp}");

        return $request->fresh();
    }

    public function assign(SupportRequest $request, User $admin, ?User $assignee): SupportRequest
    {
        $this->assertStaff($admin);
        if ($assignee && (! $assignee->isAdmin() || ! $assignee->isActive())) {
            throw new BookingRuleException('invalid_assignee', 'Choose an active admin.');
        }
        if ($assignee && ! $assignee->isSuperAdmin() && $assignee->hospital_id !== $request->hospital_id) {
            throw new BookingRuleException('invalid_assignee', 'That admin does not belong to this hospital.');
        }

        $request->forceFill(['assigned_to' => $assignee?->id, 'staff_read_at' => now()]);
        if ($assignee && $request->status === SupportRequest::OPEN) {
            $request->status = SupportRequest::IN_PROGRESS;
        }
        $request->save();
        $request->messages()->create(['sender_id' => $admin->id, 'sender_type' => SupportMessage::SYSTEM,
            'body' => $assignee ? "{$admin->name} assigned this request to {$assignee->name}." : "{$admin->name} unassigned this request.", 'created_at' => now()]);

        if ($assignee && $assignee->id !== $admin->id) {
            $this->notifier->send($assignee, 'support_assigned', 'Support request assigned to you', "{$request->reference}: {$request->subject}",
                ['route' => "/admin/support/{$request->id}", 'support_request_id' => $request->id], "support_assigned:{$request->id}:{$assignee->id}", 5);
        }

        return $request->fresh();
    }

    /** A line in the conversation written by the system (for example "support moved the appointment to ..."). It is not a user message. */
    public function note(SupportRequest $request, User $admin, string $text): void
    {
        $request->messages()->create(['sender_id' => $admin->id, 'sender_type' => SupportMessage::SYSTEM, 'body' => $this->cleanBody($text), 'created_at' => now()]);
        $request->forceFill(['last_message_at' => now(), 'staff_read_at' => now()])->save();
    }

    // --- reading ---------------------------------------------------------------------------------------------

    public function markReadByRequester(SupportRequest $request): void
    {
        SupportRequest::whereKey($request->id)->update(['requester_read_at' => now()]);
    }

    public function markReadByStaff(SupportRequest $request): void
    {
        SupportRequest::whereKey($request->id)->update(['staff_read_at' => now()]);
    }

    /** How many of this person's conversations have a reply they have not opened yet. */
    public function unreadForUser(User $user): int
    {
        return SupportRequest::query()->where('requester_id', $user->id)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('support_messages as m')
                ->whereColumn('m.support_request_id', 'support_requests.id')->whereIn('m.sender_type', [SupportMessage::STAFF, SupportMessage::SYSTEM])
                ->where(fn ($w) => $w->whereNull('support_requests.requester_read_at')->orWhereColumn('m.created_at', '>', 'support_requests.requester_read_at')))
            ->count();
    }

    /** Requests with something new from the requester that no admin has opened yet (the admin menu badge). */
    public function unreadForStaff(User $admin): int
    {
        return SupportRequest::query()->visibleToAdmin($admin)->whereNotIn('status', [SupportRequest::CLOSED])->unreadForStaff()->count();
    }

    /** Admins who should hear about a request: its assignee, otherwise every admin of the hospital who sees appointments, plus super admins. */
    public function staffFor(SupportRequest $request): \Illuminate\Support\Collection
    {
        if ($request->assigned_to && ($assignee = User::query()->active()->find($request->assigned_to))) {
            return collect([$assignee]);
        }

        return User::query()->active()->where('role', 'admin')
            ->where(fn (Builder $q) => $q->where('is_super_admin', true)->orWhere('hospital_id', $request->hospital_id))
            ->get()->filter(fn (User $a) => $a->isSuperAdmin() || $a->hasPermission('appointments.view'))->values();
    }

    // --- internals --------------------------------------------------------------------------------------------

    private function assertStaff(User $admin): void
    {
        if (! $admin->isAdmin()) {
            throw new BookingRuleException('forbidden', 'Only support staff can do that.', 403);
        }
    }

    private function cleanBody(string $text): string
    {
        $text = trim(preg_replace("/\r\n?/", "\n", $text));
        if ($text === '') {
            throw new BookingRuleException('message_required', 'Please write a message.');
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new BookingRuleException('message_too_long', 'That message is too long (limit '.self::MAX_LENGTH.' characters).');
        }

        return $text;
    }

    private function who(User $u): string
    {
        return ($u->isDoctor() ? 'Dr. ' : '').$u->name;
    }

    private function notifyStaff(SupportRequest $request, User $from, string $kind, string $title, string $body, string $key): void
    {
        $this->notifier->send($this->staffFor($request)->reject(fn (User $a) => $a->id === $from->id), $kind, $title, $body,
            ['route' => "/admin/support/{$request->id}", 'support_request_id' => $request->id, 'appointment_id' => $request->appointment_id],
            "{$kind}:{$request->id}:{$key}", 60);
    }

    /** @param  list<string>  $mailLines  subject first, then the body lines */
    private function notifyRequester(SupportRequest $request, string $kind, string $title, string $body, array $mailLines, string $key): void
    {
        $requester = $request->requester;
        if (! $requester) {
            return;
        }
        $this->notifier->send($requester, $kind, $title, $body,
            ['route' => "/{$request->requester_role}/support/{$request->id}", 'support_request_id' => $request->id, 'appointment_id' => $request->appointment_id],
            "{$kind}:{$request->id}:{$key}", 60, false,
            ['subject' => $mailLines[0].' — '.config('app.name'), 'lines' => array_slice($mailLines, 1) ?: [$body, 'Open the app or sign in on the website to read it and reply.']]);
    }

    private function newReference(): string
    {
        do {
            $reference = 'SR-'.Str::upper(Str::random(7));
        } while (SupportRequest::where('reference', $reference)->exists());

        return $reference;
    }
}
