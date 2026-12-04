<?php

namespace App\Http\Controllers\Web;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** The public website. Everything shown here is live platform data or fixed product copy: no invented figures. */
class PageController extends Controller
{
    public function landing(SettingsService $settings, AvailabilityService $availability): View|RedirectResponse
    {
        if (in_array(auth()->user()?->role, [Role::Admin, Role::Doctor, Role::Patient], true)) {
            return redirect()->route(auth()->user()->role->homeRoute());
        }

        $tz = $settings->timezone();

        // Real, public profile data only (the same fields the public doctors API already exposes).
        $featured = DoctorProfile::bookable()->with(['user', 'specialty'])->orderByDesc('experience_years')->limit(4)->get();

        // "Next available" is a convenience label, cached briefly; the booking itself always re-checks the slot.
        $next = $featured->mapWithKeys(fn (DoctorProfile $d) => [$d->user_id => Cache::remember(
            "landing.next.{$d->user_id}", 120,
            fn () => $availability->availableDates($d->user, 14)[0]['date'] ?? null,
        )]);

        return view('pages.landing', [
            'specialties' => Specialty::active()
                ->withCount(['doctorProfiles' => fn ($q) => $q->bookable()])->orderBy('name')->get(),
            'doctorCount' => DoctorProfile::bookable()->count(),
            'patientCount' => User::role(Role::Patient)->where('status', UserStatus::Active->value)->count(),
            'featured' => $featured,
            'nextAvailable' => $next->map(fn (?string $date) => $date ? $this->dayLabel($date, $tz) : null),
            'testimonials' => config('doctorapp.testimonials', []),
            'contact' => config('doctorapp.contact'),
            'app' => config('doctorapp.app'),
            'currency' => $settings->currency(),
            // The FAQ quotes the live platform rules, so it can never drift from what the system enforces.
            'rules' => [
                'cancel_hours' => $settings->int('cancellation_deadline_hours'),
                'reschedule_hours' => $settings->int('reschedule_deadline_hours'),
                'join_before' => $settings->int('join_minutes_before'),
                'join_grace' => $settings->int('join_grace_minutes'),
                'payments' => $settings->paymentsEnabled(),
                'currency' => $settings->currency(),
            ],
        ]);
    }

    /** End of a link-driven flow (account activation, password reset): the next step is the app. */
    public function done(string $what): View
    {
        return view('pages.done', ['what' => $what, 'app' => config('doctorapp.app')]);
    }

    public function terms(): View
    {
        return view('pages.terms');
    }

    public function privacy(): View
    {
        return view('pages.privacy');
    }

    public function deleteAccount(): View
    {
        return view('pages.delete-account');
    }

    private function dayLabel(string $date, string $tz): string
    {
        $day = CarbonImmutable::parse($date, $tz);
        $today = CarbonImmutable::now($tz)->startOfDay();

        return match (true) {
            $day->isSameDay($today) => 'Today',
            $day->isSameDay($today->addDay()) => 'Tomorrow',
            default => $day->format('D, j M'),
        };
    }
}
