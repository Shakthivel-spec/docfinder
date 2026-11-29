<?php

namespace App\Services;

use App\Models\ConsultationNote;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Renders the complete saved note (every field, all medicines) as a healthcare report PDF.
 * Generated on demand from the database row, never from a client-supplied payload, so the file can only ever
 * contain what was saved and what the caller is authorised to see.
 */
class ConsultationReportPdf
{
    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{filename: string, content: string} */
    public function render(ConsultationNote $note): array
    {
        $note->loadMissing(['doctor.doctorProfile.specialty', 'patient.customerProfile', 'appointment']);

        $html = view('pdf.consultation-report', [
            'note' => $note,
            'date' => $note->consultationDateLocal(),
            'doctorProfile' => $note->doctor->doctorProfile,
            'patientProfile' => $note->patient->customerProfile,
            'generatedAt' => now()->setTimezone($this->settings->timezone()),
            'timezone' => $this->settings->timezone(),
            'appName' => config('app.name', 'Doctor Around'),
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);   // the report never fetches anything
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', resource_path('views/pdf'));

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        // "Page 1 of 3" on every page, bottom right (the generated date sits in the HTML footer).
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 30, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.4, 0.45, 0.5]);

        return ['filename' => $this->filename($note), 'content' => $pdf->output()];
    }

    /** Consultation_Report_PatientName_2026-11-07.pdf */
    public function filename(ConsultationNote $note): string
    {
        $name = Str::of(Str::ascii($note->patient->name))->replaceMatches('/[^A-Za-z0-9]+/', '')->limit(40, '')->toString() ?: 'Patient';

        return 'Consultation_Report_'.$name.'_'.$note->consultationDateLocal()->format('Y-m-d').'.pdf';
    }
}
