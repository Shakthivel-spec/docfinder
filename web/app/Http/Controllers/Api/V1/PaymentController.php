<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Appointment payments for patients (PhonePe). Ownership is checked on every call; a stranger's id is a 404. */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** Start (or resume) paying for a held appointment. Returns what the PhonePe SDK / browser needs. */
    public function initiate(Request $request, Appointment $appointment): JsonResponse
    {
        abort_unless($appointment->patient_id === $request->user()->id, 404);
        $request->validate(['channel' => ['nullable', 'in:app,web']]);

        try {
            $result = $this->payments->initiate($appointment, $request->user(), $request->input('channel', 'app'));
        } catch (PaymentGatewayException $e) {
            Log::warning('Payment initiation failed', ['appointment_id' => $appointment->id, 'reason' => $e->getMessage()]);

            return response()->json(['message' => $e->userMessage(), 'error' => ['code' => $e->notConfigured ? 'payments_unavailable' : 'payment_gateway_unreachable']], 503);
        }

        return response()->json(['data' => $result['client']]);
    }

    /** The app calls this after the SDK returns (success, failure OR cancel). The answer comes from PhonePe, not the app. */
    public function verify(Request $request, Payment $payment): JsonResponse
    {
        $this->own($request, $payment);
        $payment = $this->payments->verify($payment, 'api');

        return $this->state($request, $payment);
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        $this->own($request, $payment);

        return $this->state($request, $payment);
    }

    /** Transaction history of the signed-in patient. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);
        $page = Payment::query()->where('patient_id', $request->user()->id)->with('appointment.doctor')->latest('id')
            ->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Payment $p) => $this->summary($p) + [
                'appointment_reference' => $p->appointment?->reference,
                'doctor' => $p->appointment?->doctor?->name,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * PhonePe's server-to-server callback. Public by nature, so it is authenticated by the shared credentials and, more
     * importantly, never trusted for the outcome: it only triggers a status check against PhonePe.
     */
    public function webhook(Request $request): JsonResponse
    {
        $allowed = (array) config('doctorapp.phonepe.webhook_ips', []);
        if ($allowed !== [] && ! \Symfony\Component\HttpFoundation\IpUtils::checkIp((string) $request->ip(), $allowed)) {
            Log::warning('PhonePe webhook rejected: caller address is not on the allow-list', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if (! $this->payments->webhookAuthorized($request->header('Authorization'))) {
            Log::warning('PhonePe webhook rejected: bad or missing authorization', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        try {
            $this->payments->handleWebhook((array) $request->json()->all());
        } catch (\Throwable $e) {
            // A 5xx makes PhonePe retry, which is what we want for a transient failure.
            report($e);

            return response()->json(['message' => 'Temporary error.'], 500);
        }

        return response()->json(['message' => 'OK']);
    }

    // --- helpers -------------------------------------------------------------

    private function own(Request $request, Payment $payment): void
    {
        abort_unless($payment->patient_id === $request->user()->id, 404);
    }

    private function state(Request $request, Payment $payment): JsonResponse
    {
        $appointment = $payment->appointment()->with(['doctor.doctorProfile', 'specialty', 'videoSession'])->firstOrFail();

        return response()->json([
            'data' => $this->summary($payment),
            'appointment' => (new AppointmentResource($appointment))->resolve($request),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Payment $p): array
    {
        $outcome = match (true) {
            $p->status === PaymentStatus::Paid => 'success',
            $p->status === PaymentStatus::Refunded => 'refunded',
            $p->status === PaymentStatus::Failed => 'failed',
            $p->expires_at && $p->expires_at->isPast() => 'expired',
            default => 'pending',
        };

        return [
            'id' => $p->id,
            'outcome' => $outcome,
            'status' => ['value' => $p->status->value, 'label' => $p->status->label()],
            'amount' => $p->amount,
            'currency' => $p->currency,
            'channel' => $p->channel,
            'refund_status' => $p->refund_status,
            'created_at' => $p->created_at->utc()->toIso8601String(),
            'paid_at' => $p->verified_at?->utc()->toIso8601String(),
        ];
    }
}
