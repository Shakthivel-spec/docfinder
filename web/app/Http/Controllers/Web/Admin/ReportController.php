<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports, SettingsService $settings): View|Response
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'hospital_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'status' => ['nullable', \Illuminate\Validation\Rule::enum(\App\Enums\AppointmentStatus::class)],
            'payment_status' => ['nullable', \Illuminate\Validation\Rule::enum(\App\Enums\PaymentStatus::class)],
        ]);
        $admin = $request->user();
        $filters = $request->only('hospital_id', 'doctor_id', 'status', 'payment_status');

        $tz = $settings->timezone();
        $to = $request->filled('to') ? CarbonImmutable::createFromFormat('Y-m-d', $request->query('to'), $tz) : CarbonImmutable::now($tz);
        $from = $request->filled('from') ? CarbonImmutable::createFromFormat('Y-m-d', $request->query('from'), $tz) : $to->subDays(29);

        $report = $reports->forAdmin($admin, $filters)->range($from, $to);

        if ($request->query('export') === 'csv') {
            return $this->csv($report, $from, $to);
        }

        return view('admin.reports', [
            'report' => $report,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'paymentsEnabled' => $settings->paymentsEnabled(),
            'currency' => $settings->currency(),
            'filters' => $filters,
            'hospitals' => $admin->isSuperAdmin() ? \App\Models\Hospital::orderBy('name')->get(['id', 'name']) : collect(),
            'doctors' => \App\Models\User::query()->role(\App\Enums\Role::Doctor)->visibleToAdmin($admin)
                ->when(filled($filters['hospital_id'] ?? null) && $admin->isSuperAdmin(), fn ($q) => $q->where('hospital_id', (int) $filters['hospital_id']))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function csv(array $report, CarbonImmutable $from, CarbonImmutable $to): Response
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['Doctor', 'Total', 'Completed', 'Cancelled', 'No-show', 'Revenue (paid)']);
        foreach ($report['by_doctor'] as $row) {
            // Prefix cells that could be read as spreadsheet formulas.
            $name = preg_match('/^[=+\-@\t\r]/', $row->doctor->name ?? '') ? "'".$row->doctor->name : ($row->doctor->name ?? 'Unknown');
            fputcsv($out, [$name, $row->total, $row->completed, $row->cancelled, $row->no_show, $row->revenue]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="report-'.$from->toDateString().'-to-'.$to->toDateString().'.csv"',
        ]);
    }
}
