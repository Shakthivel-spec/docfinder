<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly AuditService $audit,
        private readonly SettingsService $settings,
    ) {}

    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'doctor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tz = $this->settings->timezone();

        $appointments = Appointment::query()->visibleToAdmin($request->user())->with(['patient', 'doctor.doctorProfile'])
            ->when($request->query('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->query('payment_status'), fn (Builder $q, $v) => $q->where('payment_status', $v))
            ->when($request->query('doctor_id'), fn (Builder $q, $v) => $q->where('doctor_id', $v))
            ->when($request->query('from'), fn (Builder $q, $v) => $q->where('starts_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', $v, $tz)->startOfDay()->utc()))
            ->when($request->query('to'), fn (Builder $q, $v) => $q->where('starts_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', $v, $tz)->endOfDay()->utc()))
            ->when(trim((string) $request->query('q')), function (Builder $q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('reference', 'like', $like)
                    ->orWhereHas('patient', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('doctor', fn (Builder $d) => $d->where('name', 'like', $like)));
            })
            ->latest('starts_at')->paginate($this->perPage($request, 20))->withQueryString();

        return view('admin.appointments.index', [
            'appointments' => $appointments,
            'doctors' => User::query()->role(Role::Doctor)->visibleToAdmin($request->user())->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('q', 'status', 'payment_status', 'doctor_id', 'from', 'to'),
            'timezone' => $tz,
        ]);
    }

    public function show(Appointment $appointment): View
    {
        $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'events.actor', 'videoSession.events.user', 'payments', 'timeChanges.admin', 'reminders']);

        // Overrides go through the state machine. Cancelling has its own action; rescheduling needs a new slot.
        $overrides = collect($appointment->status->allowedTransitions())
            ->reject(fn ($s) => in_array($s, [AppointmentStatus::Cancelled, AppointmentStatus::Rescheduled], true)
                || ($appointment->status === AppointmentStatus::PendingPayment && $s === AppointmentStatus::Confirmed))
            ->values();

        return view('admin.appointments.show', [
            'appointment' => $appointment,
            'overrides' => $overrides,
            'timezone' => $this->settings->timezone(),
            'canCancel' => $this->bookings->cancelBlocker($appointment, auth()->user()) === null,
            'canChangeTime' => auth()->user()->isSuperAdmin() && auth()->user()->hasPermission('appointments.update') && $this->bookings->timeOverrideBlocker($appointment) === null,
            // What was actually delivered about this appointment, per person and channel (mail, in-app, push).
            'deliveries' => \App\Models\NotificationLog::query()->where('appointment_id', $appointment->id)->with('user')->latest('id')->limit(40)->get(),
            'supportRequests' => $appointment->supportRequests()->with('requester')->latest('id')->get(),
        ]);
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $old = $appointment->status->value;

        $this->bookings->cancel($appointment, $request->user(), $request->input('reason'));
        $this->audit->record('appointment.cancelled_by_admin', $appointment, ['status' => $old], ['status' => 'cancelled', 'reason' => $request->input('reason')]);

        return back()->with('success', 'Appointment cancelled. Both participants were notified.');
    }

    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(AppointmentStatus::class)],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $old = $appointment->status->value;
        $this->bookings->adminSetStatus($appointment, $request->user(), AppointmentStatus::from($data['status']), $data['reason']);
        $this->audit->record('appointment.status_override', $appointment, ['status' => $old], ['status' => $data['status'], 'reason' => $data['reason']]);

        return back()->with('success', 'Status updated.');
    }

    public function markPaid(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->bookings->markPaid($appointment, $request->user());
        $this->audit->record('appointment.payment_recorded', $appointment, new: ['payment_status' => 'paid', 'amount' => $appointment->fee_amount]);

        return back()->with('success', 'Payment recorded and the appointment is confirmed.');
    }

    public function markRefunded(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->bookings->markRefunded($appointment, $request->user());
        $this->audit->record('appointment.refund_recorded', $appointment, new: ['payment_status' => 'refunded']);

        return back()->with('success', 'Refund recorded.');
    }
}
