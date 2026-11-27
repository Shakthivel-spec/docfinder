<?php

namespace App\Http\Controllers\Web\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveConsultationNoteRequest;
use App\Models\ConsultationNote;
use App\Services\AuditService;
use App\Services\ConsultationNoteService;
use App\Services\ConsultationReportPdf;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Consultation notes on the web. Same service, same policy and same validation as the mobile API: the doctor who wrote a
 * note edits it, patients see only final notes about themselves (in the app), nobody else sees anything.
 */
class NoteController extends Controller
{
    public function __construct(
        private readonly ConsultationNoteService $notes,
        private readonly ConsultationReportPdf $pdf,
        private readonly AuditService $audit,
        private readonly SettingsService $settings,
    ) {}

    /** Reports: the doctor's notes by date, with search. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:all,today,week,month,custom'], 'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'q' => ['nullable', 'string', 'max:100'], 'sort' => ['nullable', 'in:newest,oldest'],
        ]);
        if (($filters['from'] ?? null) || ($filters['to'] ?? null)) {
            $filters['period'] = 'custom';
        }

        return view('doctor.reports.index', [
            'notes' => $this->notes->history($request->user(), $filters + ['per_page' => 15]),
            'filters' => $request->only('period', 'from', 'to', 'q', 'sort'), 'timezone' => $this->settings->timezone(),
        ]);
    }

    public function show(Request $request, int $note): View
    {
        $n = ConsultationNote::with(['patient', 'appointment'])->findOrFail($note);
        Gate::authorize('view', $n);

        return view('doctor.reports.show', ['note' => $n, 'timezone' => $this->settings->timezone()]);
    }

    /** The write/edit form for one consultation. */
    public function edit(Request $request, int $appointment): View|RedirectResponse
    {
        $a = $request->user()->doctorAppointments()->with('patient')->findOrFail($appointment);
        $note = ConsultationNote::where('appointment_id', $a->id)->first();
        $blocker = $this->notes->blocker($a);

        if ($blocker && ! $note) {
            return redirect()->route('doctor.appointments.show', $a->id)->with('error', $blocker);
        }

        return view('doctor.reports.form', ['a' => $a, 'note' => $note, 'blocked' => $blocker, 'timezone' => $this->settings->timezone()]);
    }

    public function store(SaveConsultationNoteRequest $request, int $appointment): RedirectResponse
    {
        $a = $request->user()->doctorAppointments()->findOrFail($appointment);
        Gate::authorize('create', [ConsultationNote::class, $a]);

        $note = $this->notes->create($request->user(), $a, $request->validated());

        return redirect()->route('doctor.reports.show', $note->id)->with('success', $note->status === ConsultationNote::FINAL ? 'Notes saved and shared with the patient.' : 'Draft saved. It stays private until you finalise it.');
    }

    public function update(SaveConsultationNoteRequest $request, int $note): RedirectResponse
    {
        $n = ConsultationNote::findOrFail($note);
        Gate::authorize('update', $n);

        $n = $this->notes->update($n, $request->validated());

        return redirect()->route('doctor.reports.show', $n->id)->with('success', $n->status === ConsultationNote::FINAL ? 'Notes updated.' : 'Draft saved.');
    }

    public function pdf(Request $request, int $note): Response
    {
        $n = ConsultationNote::with(['patient', 'doctor.doctorProfile.specialty', 'appointment'])->findOrFail($note);
        Gate::authorize('export', $n);

        $report = $this->pdf->render($n);
        $this->audit->record('consultation_note.exported', $n, [], ['format' => 'pdf']);

        return response($report['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$report['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
