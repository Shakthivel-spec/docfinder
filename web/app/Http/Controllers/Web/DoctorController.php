<?php

namespace App\Http\Controllers\Web;

use App\Enums\ConsultationMode;
use App\Http\Controllers\Controller;
use App\Models\Specialty;
use App\Services\DoctorDirectory;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public doctor discovery. Only bookable doctors, and only public profile fields, are ever shown. */
class DoctorController extends Controller
{
    public function __construct(private readonly DoctorDirectory $directory, private readonly SettingsService $settings) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'specialty_id' => ['nullable', 'integer'],
            'hospital_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:'.implode(',', DoctorDirectory::SORTS)],
        ]);

        return view('doctors.index', [
            'doctors' => $this->directory->search($filters, 9),
            'specialties' => Specialty::active()->orderBy('name')->get(),
            'hospitals' => \App\Models\Hospital::bookable()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'currency' => $this->settings->currency(),
        ]);
    }

    public function show(int $doctor): View
    {
        $profile = $this->directory->find($doctor) ?? abort(404);

        $modes = collect($profile->modes())
            ->filter(fn (ConsultationMode $m) => in_array($m->value, $this->settings->enabledModes(), true))
            ->values();

        return view('doctors.show', [
            'doctor' => $profile,
            'modes' => $modes,
            'timezone' => $this->settings->timezone(),
            'currency' => $this->settings->currency(),
            'advanceDays' => $this->settings->int('advance_booking_days'),
        ]);
    }
}
