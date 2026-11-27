<?php

namespace App\Http\Controllers\Web;

use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BookingRuleException;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CustomerProfile;
use App\Models\Hospital;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\BookingService;
use App\Services\DoctorDirectory;
use App\Services\EmailCodeService;
use App\Services\Payments\PaymentService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Public patient booking on the website, without an account:
 *   hospital -> doctor -> date and slot -> your details (and the fee) -> email code -> PhonePe payment -> confirmation.
 *
 * Who is booking is proven by a code emailed to the address they typed, so nobody can book (or trigger emails) in someone
 * else's name. After that, every page about the booking is reached through a signed, tamper-proof link, and a payment is
 * only ever confirmed by the server asking PhonePe, never by the browser coming back.
 */
class BookingController extends Controller
{
    private const DRAFT = 'booking.draft';

    public function __construct(
        private readonly DoctorDirectory $directory,
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookings,
        private readonly EmailCodeService $codes,
        private readonly PaymentService $payments,
        private readonly SettingsService $settings,
    ) {}

    /** Step 1: which hospital. */
    public function hospitals(): View|RedirectResponse
    {
        $hospitals = Hospital::bookable()->whereHas('doctors', fn ($d) => $d->where('status', 'active'))
            ->withCount(['doctors' => fn ($d) => $d->where('status', 'active')])->orderBy('name')->get();

        if ($hospitals->count() === 1) {
            return redirect()->route('doctors.index', ['hospital_id' => $hospitals->first()->id]);
        }

        return view('booking.hospitals', ['hospitals' => $hospitals]);
    }

    /** Step 4: details form. The slot is re-checked here and again, under a lock, when the booking is made. */
    public function details(Request $request): View|RedirectResponse
    {
        [$profile, $start] = $this->chosen($request->query('doctor'), $request->query('starts_at'));
        if (! $profile || ! $start) {
            return redirect()->route('doctors.index')->with('error', 'Please choose a doctor and a time.');
        }
        if (! $this->availability->findBookableSlot($profile->user, $start)) {
            return redirect()->route('doctors.show', $profile->user_id)->with('error', 'That time was just taken. Please pick another one.');
        }

        return view('booking.details', [
            'doctor' => $profile, 'start' => $start->setTimezone($this->settings->timezone()),
            'currency' => $this->settings->currency(), 'online' => $this->payments->isEnabled() && $profile->consultation_fee > 0,
            'draft' => session(self::DRAFT, []),
        ]);
    }

    /** Stores the details and emails a code. Nothing is booked yet. */
    public function request(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'doctor' => ['required', 'integer'], 'starts_at' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 \-()]{7,20}$/'],
            'note' => ['nullable', 'string', 'max:500'], 'accept_terms' => ['accepted'],
        ]);
        [$profile, $start] = $this->chosen($data['doctor'], $data['starts_at']);
        abort_unless($profile && $start, 404);
        if (! $this->availability->findBookableSlot($profile->user, $start)) {
            return redirect()->route('doctors.show', $profile->user_id)->with('error', 'That time was just taken. Please pick another one.');
        }

        session([self::DRAFT => [
            'doctor_id' => $profile->user_id, 'starts_at' => $start->toIso8601String(), 'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])), 'phone' => $data['phone'] ?? null, 'note' => $data['note'] ?? null,
            'key' => Str::random(40),
        ]]);

        try {
            $this->codes->send($data['email'], 'booking', $data['name']);
        } catch (BookingRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('booking.verify')->with('info', 'We emailed a 6-digit code to '.strtolower(trim($data['email'])).'.');
    }

    public function verify(): View|RedirectResponse
    {
        $draft = session(self::DRAFT);
        if (! $draft) {
            return redirect()->route('doctors.index');
        }

        return view('booking.verify', ['email' => $draft['email'], 'doctorId' => $draft['doctor_id']]);
    }

    public function resend(): RedirectResponse
    {
        $draft = session(self::DRAFT) ?? abort(404);
        try {
            $this->codes->send($draft['email'], 'booking', $draft['name']);
        } catch (BookingRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'We sent a new code.');
    }

    /** Checks the code, then makes the booking (once: the draft's key is the idempotency key). */
    public function confirm(Request $request): RedirectResponse
    {
        $draft = session(self::DRAFT) ?? abort(404);
        $request->validate(['code' => ['required', 'digits:6']]);

        if (! $this->codes->verify($draft['email'], 'booking', $request->input('code'))) {
            return back()->withErrors(['code' => 'That code is not right or has expired. Check the email or ask for a new code.']);
        }

        try {
            $patient = $this->resolvePatient($draft);
            $profile = $this->directory->find($draft['doctor_id']) ?? throw new BookingRuleException('doctor_unavailable', 'This doctor is not currently accepting appointments.');
            $appointment = $this->bookings->book(
                $patient, $profile->user, CarbonImmutable::parse($draft['starts_at']), ConsultationMode::Video, $draft['note'], $draft['key'],
            );
        } catch (BookingRuleException $e) {
            // The code was consumed; a new one is needed only if they start again.
            session()->forget(self::DRAFT);

            return redirect()->route('doctors.index')->with('error', $e->getMessage());
        }

        session()->forget(self::DRAFT);

        if ($appointment->status === \App\Enums\AppointmentStatus::PendingPayment) {
            return $this->toPayment($appointment, $patient);
        }

        return redirect(URL::signedRoute('booking.status', $appointment));
    }

    /** The booking page, reached only through a signed link (the confirmation email and the redirects below). */
    public function status(Appointment $appointment): View
    {
        $appointment->load(['doctor.doctorProfile', 'hospital', 'payments']);

        return view('booking.status', ['a' => $appointment, 'timezone' => $this->settings->timezone(), 'payable' => $this->payments->isEnabled()]);
    }

    /** "Pay now" / "Try again". */
    public function pay(Appointment $appointment): RedirectResponse
    {
        return $this->toPayment($appointment, $appointment->patient()->firstOrFail());
    }

    /** Where PhonePe sends the browser back. The URL proves nothing: the server asks PhonePe. */
    public function paymentReturn(Appointment $appointment): RedirectResponse
    {
        foreach ($appointment->payments()->where('provider', 'phonepe')->where('status', PaymentStatus::Pending->value)->get() as $payment) {
            $this->payments->verify($payment, 'api');
        }

        return redirect(URL::signedRoute('booking.status', $appointment));
    }

    // ---------------------------------------------------------------------------

    private function toPayment(Appointment $appointment, User $patient): RedirectResponse
    {
        try {
            $result = $this->payments->initiate($appointment, $patient, 'web', URL::signedRoute('booking.return', $appointment));
        } catch (PaymentGatewayException $e) {
            return redirect(URL::signedRoute('booking.status', $appointment))->with('error', $e->userMessage());
        } catch (BookingRuleException $e) {
            return redirect(URL::signedRoute('booking.status', $appointment))->with('error', $e->getMessage());
        }

        return redirect()->away($result['client']['redirect_url']);
    }

    /** @return array{0: ?\App\Models\DoctorProfile, 1: ?CarbonImmutable} */
    private function chosen(mixed $doctorId, mixed $startsAt): array
    {
        $profile = is_numeric($doctorId) ? $this->directory->find((int) $doctorId) : null;
        try {
            $start = $startsAt ? CarbonImmutable::parse((string) $startsAt)->utc() : null;
        } catch (\Throwable) {
            $start = null;
        }

        return [$profile, $start];
    }

    /** The patient behind this email: the existing one (the code proved the address is theirs) or a new passwordless one. */
    private function resolvePatient(array $d): User
    {
        $user = User::withTrashed()->where('email', $d['email'])->first();
        if ($user) {
            if ($user->trashed() || $user->role !== Role::Patient || ! $user->isActive()) {
                throw new BookingRuleException('email_unavailable', 'This email address cannot be used for online booking. Please use a different one.', 422);
            }
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user;
        }

        $user = new User(['name' => $d['name'], 'email' => $d['email']]);
        // No password: they can set one from "Forgot password" in the app. Phone is kept only if nobody else has it.
        $phoneFree = $d['phone'] && ! User::where('phone', $d['phone'])->exists();
        $user->forceFill([
            'role' => Role::Patient, 'status' => UserStatus::Active, 'password' => null, 'phone' => $phoneFree ? $d['phone'] : null,
            'email_verified_at' => now(), 'terms_accepted_at' => now(),
        ])->save();
        CustomerProfile::firstOrCreate(['user_id' => $user->id]);

        return $user;
    }
}
