<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveConsultationNoteRequest;
use App\Http\Resources\ConsultationNoteResource;
use App\Models\ConsultationNote;
use App\Services\AuditService;
use App\Services\ConsultationNoteService;
use App\Services\ConsultationReportPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Consultation notes for both roles. Routes are role-gated (doctor/*, patient/*); every note is additionally
 * authorised through ConsultationNotePolicy, so a guessed id never reveals someone else's record.
 */
class ConsultationNoteController extends Controller
{
    private const WITH = ['doctor.doctorProfile.specialty', 'patient.customerProfile', 'appointment'];

    public function __construct(
        private readonly ConsultationNoteService $notes,
        private readonly ConsultationReportPdf $pdf,
        private readonly AuditService $audit,
    ) {}

    /** Notes of this consultation, or `data: null` when none were started yet (the editor opens empty). */
    public function forAppointment(Request $request, int $appointment): JsonResponse
    {
        $found = $request->user()->doctorAppointments()->findOrFail($appointment);
        $note = ConsultationNote::with(self::WITH)->where('appointment_id', $found->id)->first();
        $blocker = $this->notes->blocker($found);

        return response()->json([
            'data' => $note ? new ConsultationNoteResource($note) : null,
            'meta' => ['can_write' => $blocker === null, 'blocked_reason' => $blocker],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(SaveConsultationNoteRequest $request, int $appointment): JsonResponse
    {
        $found = $request->user()->doctorAppointments()->with('videoSession')->findOrFail($appointment);
        Gate::authorize('create', [ConsultationNote::class, $found]);

        $note = $this->notes->create($request->user(), $found, $request->validated());
        $this->audit->record('consultation_note.created', $note, [], ['status' => $note->status]);

        return (new ConsultationNoteResource($note->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function update(SaveConsultationNoteRequest $request, int $note): ConsultationNoteResource
    {
        $found = ConsultationNote::findOrFail($note);
        Gate::authorize('update', $found);

        $before = $found->status;
        $updated = $this->notes->update($found, $request->validated());
        // Field names only: the audit trail must not become a second copy of the clinical text.
        $this->audit->record('consultation_note.updated', $updated, ['status' => $before], [
            'status' => $updated->status, 'revision' => $updated->revision, 'fields' => array_keys($request->validated()),
        ]);

        return new ConsultationNoteResource($updated->load(self::WITH));
    }

    /** History for the signed-in user: a doctor's own notes, or a patient's own finalised notes. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:today,week,month'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,oldest'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        return ConsultationNoteResource::collection($this->notes->history($request->user(), $filters));
    }

    public function show(Request $request, int $note): ConsultationNoteResource
    {
        $found = ConsultationNote::with(self::WITH)->findOrFail($note);
        Gate::authorize('view', $found);

        return new ConsultationNoteResource($found);
    }

    public function pdf(Request $request, int $note): Response
    {
        $found = ConsultationNote::with(self::WITH)->findOrFail($note);
        Gate::authorize('export', $found);

        $report = $this->pdf->render($found);
        $this->audit->record('consultation_note.exported', $found, [], ['format' => 'pdf']);

        return response($report['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$report['filename'].'"',
            'Content-Length' => (string) strlen($report['content']),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
