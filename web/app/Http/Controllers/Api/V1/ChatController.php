<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Patient <-> doctor chat. Both roles use the same endpoints; every conversation is checked to include the caller
 * (anyone else gets a 404) and sending is allowed only while an appointment between the two permits it.
 */
class ChatController extends Controller
{
    public function __construct(private readonly ChatService $chat, private readonly SettingsService $settings) {}

    public function conversations(Request $request): JsonResponse
    {
        $me = $request->user();
        $rows = $this->chat->conversationsFor($me)->map(fn (Conversation $c) => $this->conversationPayload($c, $me));

        return response()->json(['data' => $rows->values(), 'meta' => ['unread' => $this->chat->totalUnread($me)]]);
    }

    /** Opens (or creates) the conversation with the other person of one of my appointments. */
    public function open(Request $request): JsonResponse
    {
        $data = $request->validate(['appointment_id' => ['required', 'integer']]);
        $me = $request->user();

        $appointment = Appointment::query()->whereKey($data['appointment_id'])
            ->where(fn ($q) => $q->where('patient_id', $me->id)->orWhere('doctor_id', $me->id))->firstOrFail();
        $other = User::findOrFail($me->id === $appointment->doctor_id ? $appointment->patient_id : $appointment->doctor_id);

        return response()->json(['data' => $this->conversationPayload($this->chat->open($me, $other)->load(['doctor.doctorProfile', 'patient']), $me)]);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        $this->mine($conversation, $me);
        $request->validate(['before' => ['nullable', 'integer'], 'after' => ['nullable', 'integer'], 'limit' => ['nullable', 'integer', 'between:1,100']]);

        $messages = $this->chat->messages(
            $conversation,
            $request->filled('before') ? (int) $request->query('before') : null,
            $request->filled('after') ? (int) $request->query('after') : null,
            (int) $request->query('limit', 40),
        );

        return response()->json([
            'data' => $messages->map(fn (ChatMessage $m) => $this->messagePayload($m, $me))->values(),
            'meta' => [
                'can_send' => $this->chat->canSend($conversation),
                'unread' => $this->chat->unreadIn($conversation, $me),
                'muted' => $this->chat->isMutedFor($conversation, $me),
                'has_more' => $messages->isNotEmpty() && $conversation->messages()->where('id', '<', $messages->first()->id)->exists(),
                'timezone' => $this->settings->timezone(),
            ],
        ]);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        $this->mine($conversation, $me);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.(ChatService::MAX_LENGTH * 2)], 'client_id' => ['nullable', 'string', 'max:64']]);

        $message = $this->chat->send($conversation, $me, $data['body'], $data['client_id'] ?? null);

        return response()->json(['data' => $this->messagePayload($message, $me)], 201);
    }

    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        $this->mine($conversation, $me);
        $this->chat->markRead($conversation, $me);

        return response()->json(['meta' => ['unread' => $this->chat->totalUnread($me)]]);
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->chat->totalUnread($request->user())]]);
    }

    /** Mute or unmute message notifications for one conversation (either person). Messages still arrive; only the push stops. */
    public function mute(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        $this->mine($conversation, $me);
        $data = $request->validate(['muted' => ['required', 'boolean']]);
        $this->chat->setConversationMuted($conversation, $me, (bool) $data['muted']);

        return response()->json(['data' => ['id' => $conversation->id, 'muted' => $this->chat->isMutedFor($conversation->fresh(), $me)]]);
    }

    /** The doctor's "do not disturb for messages" switch (everything at once), plus whether a call is silencing pushes right now. */
    public function settings(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->settingsPayload($request->user())]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate(['messages_muted' => ['required', 'boolean']]);
        abort_unless($me->doctorProfile, 403);
        $me->doctorProfile->forceFill(['messages_muted' => (bool) $data['messages_muted']])->save();

        return response()->json(['data' => $this->settingsPayload($me->fresh('doctorProfile'))]);
    }

    /** @return array{messages_muted: bool, in_consultation: bool} */
    private function settingsPayload(User $me): array
    {
        return [
            'messages_muted' => (bool) $me->doctorProfile?->messages_muted,
            'in_consultation' => $me->isDoctor() && $this->chat->inConsultation($me),
        ];
    }

    // ---------------------------------------------------------------------------

    private function mine(Conversation $conversation, User $me): void
    {
        abort_unless($conversation->includes($me), 404);
    }

    /** @return array<string, mixed> */
    private function conversationPayload(Conversation $c, User $me): array
    {
        $other = $c->otherParty($me);
        $last = $c->messages()->latest('id')->first();

        return [
            'id' => $c->id,
            'other' => [
                'id' => $other->id,
                'name' => $other->isDoctor() ? ($other->doctorProfile?->displayName() ?? $other->name) : $other->name,
                'role' => $other->role->value,
                'photo_url' => $other->photoUrl(),
            ],
            'last_message' => $last ? [
                'preview' => mb_strimwidth($last->body, 0, 80, '…'),
                'mine' => $last->sender_id === $me->id,
                'created_at' => $last->created_at->utc()->toIso8601String(),
            ] : null,
            'last_message_at' => $c->last_message_at?->utc()->toIso8601String(),
            'unread' => $this->chat->unreadIn($c, $me),
            'can_send' => $this->chat->canSend($c),
            'muted' => $this->chat->isMutedFor($c, $me),
        ];
    }

    /** @return array<string, mixed> */
    private function messagePayload(ChatMessage $m, User $me): array
    {
        return [
            'id' => $m->id,
            'body' => $m->body,
            'mine' => $m->sender_id === $me->id,
            'created_at' => $m->created_at->utc()->toIso8601String(),
            'read' => $m->read_at !== null,
            'read_at' => $m->read_at?->utc()->toIso8601String(),
            'client_id' => $m->sender_id === $me->id ? $m->client_id : null,
        ];
    }
}
