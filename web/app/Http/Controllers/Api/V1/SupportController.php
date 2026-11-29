<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Services\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Support for patients and doctors (mobile app). A person only ever sees their OWN requests: any other id is a 404.
 * Staff answer from the admin console; replies reach the app as a push + inbox entry and appear here.
 */
class SupportController extends Controller
{
    public function __construct(private readonly SupportService $support) {}

    public function categories(): JsonResponse
    {
        return response()->json(['data' => collect(SupportRequest::CATEGORIES)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'appointment_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(SupportRequest::STATUSES))],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $page = SupportRequest::query()->where('requester_id', $request->user()->id)
            ->with(['appointment.doctor.doctorProfile', 'appointment.patient'])
            ->when($data['appointment_id'] ?? null, fn ($q, $id) => $q->where('appointment_id', $id))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('last_message_at')->orderByDesc('id')->paginate((int) ($data['per_page'] ?? 20));

        return response()->json([
            'data' => $page->getCollection()->map(fn (SupportRequest $r) => $this->present($r, false))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'unread' => $this->support->unreadForUser($request->user())],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupportRequest::CATEGORIES))],
            'message' => ['required', 'string', 'max:'.SupportService::MAX_LENGTH],
            'appointment_id' => ['nullable', 'integer'],
        ]);

        $result = $this->support->open($request->user(), $data['category'], $data['message'], $data['appointment_id'] ?? null);

        return response()->json([
            'message' => $result['created'] ? 'Your request was sent to our support team.' : 'Your message was added to your open request.',
            'data' => $this->present($result['request']->load(['appointment.doctor.doctorProfile', 'appointment.patient']), true),
        ], $result['created'] ? 201 : 200);
    }

    public function show(Request $request, int $supportRequest): JsonResponse
    {
        $r = $this->mine($request, $supportRequest);
        $payload = $this->present($r, true); // before marking read, so the response still says which messages were new
        $this->support->markReadByRequester($r);

        return response()->json(['data' => $payload]);
    }

    public function message(Request $request, int $supportRequest): JsonResponse
    {
        $r = $this->mine($request, $supportRequest);
        $data = $request->validate(['message' => ['required', 'string', 'max:'.SupportService::MAX_LENGTH]]);

        $this->support->reply($r, $request->user(), $data['message']);

        return response()->json(['message' => 'Sent.', 'data' => $this->present($r->fresh(['appointment.doctor.doctorProfile', 'appointment.patient']), true)], 201);
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->support->unreadForUser($request->user())]]);
    }

    // ---------------------------------------------------------------------------------------------------------

    private function mine(Request $request, int $id): SupportRequest
    {
        return SupportRequest::query()->where('requester_id', $request->user()->id)
            ->with(['appointment.doctor.doctorProfile', 'appointment.patient'])->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function present(SupportRequest $r, bool $withMessages): array
    {
        $a = $r->appointment;
        $last = $withMessages ? null : $r->messages()->latest('id')->first();

        $out = [
            'id' => $r->id,
            'reference' => $r->reference,
            'category' => ['value' => $r->category, 'label' => $r->categoryLabel()],
            'subject' => $r->subject,
            'status' => ['value' => $r->status, 'label' => $r->statusLabel()],
            'is_closed' => $r->status === SupportRequest::CLOSED,
            'appointment' => $a ? [
                'id' => $a->id,
                'reference' => $a->reference,
                'starts_at' => $a->starts_at->utc()->toIso8601String(),
                'ends_at' => $a->ends_at->utc()->toIso8601String(),
                'status' => ['value' => $a->status->value, 'label' => $a->status->label()],
                'doctor_name' => $a->doctor?->doctorProfile?->displayName() ?? $a->doctor?->name,
                'patient_name' => $a->patient?->name,
            ] : null,
            'unread' => $r->unreadForRequester() > 0,
            'last_message_at' => $r->last_message_at?->utc()->toIso8601String(),
            'last_message' => $last ? \Illuminate\Support\Str::limit((string) $last->body, 120) : null,
            'created_at' => $r->created_at->utc()->toIso8601String(),
        ];

        if ($withMessages) {
            $out['messages'] = $r->messages()->get()->map(fn (SupportMessage $m) => [
                'id' => $m->id,
                'from' => $m->sender_type,   // requester (me) | staff | system
                'sender' => $m->sender_type === SupportMessage::STAFF ? 'Doctor Around Support' : ($m->sender_type === SupportMessage::SYSTEM ? 'System' : 'You'),
                'body' => (string) $m->body,
                'created_at' => $m->created_at->utc()->toIso8601String(),
            ])->values();
        }

        return $out;
    }
}
