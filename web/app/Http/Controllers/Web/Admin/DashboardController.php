<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\ReportService;
use App\Services\SettingsService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ReportService $reports, SettingsService $settings): View
    {
        return view('admin.dashboard', [
            'stats' => $reports->forAdmin(auth()->user())->dashboard(),
            // Patient names are only shown to admins who may manage appointments.
            'recent' => auth()->user()->hasPermission('appointments.view')
                ? Appointment::visibleToAdmin(auth()->user())->with(['patient', 'doctor.doctorProfile'])->latest('id')->limit(8)->get()
                : collect(),
            // The next consultations (same permission as the recent list: it shows patient names).
            'upcomingList' => auth()->user()->hasPermission('appointments.view')
                ? Appointment::visibleToAdmin(auth()->user())->upcoming()->where('ends_at', '>=', now())->with(['patient', 'doctor.doctorProfile'])->orderBy('starts_at')->limit(6)->get()
                : collect(),
            'timezone' => $settings->timezone(),
            'videoConfigured' => app(\App\Services\Video\VideoService::class)->isConfigured(),
        ]);
    }
}
