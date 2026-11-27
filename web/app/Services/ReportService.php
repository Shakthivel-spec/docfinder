<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aggregate queries for the admin dashboard and reports. Ranges are by appointment start time (UTC bounds).
 *
 * Every query starts from {@see appts()} / {@see users()}, which apply the hospital the report is scoped to and the
 * optional doctor / status / payment filters, so a hospital admin's numbers can never include another hospital.
 */
class ReportService
{
    private ?int $hospitalId = null;

    private ?int $doctorId = null;

    private ?string $status = null;

    private ?string $paymentStatus = null;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * A copy scoped for this admin: a hospital admin is pinned to their hospital; a super admin sees everything
     * unless they pick a hospital in $filters.
     *
     * @param  array{hospital_id?: mixed, doctor_id?: mixed, status?: mixed, payment_status?: mixed}  $filters
     */
    public function forAdmin(User $admin, array $filters = []): static
    {
        $copy = clone $this;
        $pinned = $admin->scopedHospitalId();
        $copy->hospitalId = $pinned ?? (filled($filters['hospital_id'] ?? null) ? (int) $filters['hospital_id'] : null);
        $copy->doctorId = filled($filters['doctor_id'] ?? null) ? (int) $filters['doctor_id'] : null;
        $copy->status = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;
        $copy->paymentStatus = filled($filters['payment_status'] ?? null) ? (string) $filters['payment_status'] : null;

        return $copy;
    }

    private function appts(): Builder
    {
        return Appointment::query()
            ->when($this->hospitalId !== null, fn (Builder $q) => $q->where('appointments.hospital_id', $this->hospitalId))
            ->when($this->doctorId, fn (Builder $q, $id) => $q->where('appointments.doctor_id', $id))
            ->when($this->status, fn (Builder $q, $s) => $q->where('appointments.status', $s))
            ->when($this->paymentStatus, fn (Builder $q, $s) => $q->where('appointments.payment_status', $s));
    }

    private function users(Role $role): Builder
    {
        $query = User::query()->role($role);
        if ($this->hospitalId === null) {
            return $query;
        }

        return $role === Role::Patient
            ? $query->where(fn (Builder $q) => $q->where('users.hospital_id', $this->hospitalId)
                ->orWhereIn('users.id', Appointment::query()->where('hospital_id', $this->hospitalId)->select('patient_id')))
            : $query->where('users.hospital_id', $this->hospitalId);
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $tz = $this->settings->timezone();
        $todayStart = CarbonImmutable::now($tz)->startOfDay()->utc();
        $todayEnd = CarbonImmutable::now($tz)->endOfDay()->utc();

        $byStatus = $this->appts()->select('appointments.status', DB::raw('count(*) as c'))->groupBy('appointments.status')->pluck('c', 'status');

        $data = [
            'total' => (int) $byStatus->sum(),
            'by_status' => $byStatus->map(fn ($c) => (int) $c)->all(),
            'patients' => $this->users(Role::Patient)->count(),
            'active_doctors' => $this->users(Role::Doctor)->active()->count(),
            'invited_doctors' => $this->users(Role::Doctor)->where('status', 'invited')->count(),
            'upcoming' => $this->appts()->upcoming()->count(),
            'today' => $this->appts()->whereBetween('starts_at', [$todayStart, $todayEnd])
                ->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))->count(),
            'completed' => (int) ($byStatus[AppointmentStatus::Completed->value] ?? 0),
            'cancelled' => (int) ($byStatus[AppointmentStatus::Cancelled->value] ?? 0),
            'no_show' => (int) ($byStatus[AppointmentStatus::NoShow->value] ?? 0),
            'series' => $this->dailyBookings(CarbonImmutable::now($tz)->subDays(13)->startOfDay(), CarbonImmutable::now($tz)->endOfDay()),
        ];

        if ($this->settings->paymentsEnabled()) {
            $data['payments'] = [
                'paid_total' => (int) $this->appts()->where('payment_status', PaymentStatus::Paid->value)->sum('fee_amount'),
                'pending_count' => $this->appts()->where('payment_status', PaymentStatus::Pending->value)->count(),
                'refund_pending_count' => $this->appts()->where('payment_status', PaymentStatus::RefundPending->value)->count(),
                'currency' => $this->settings->currency(),
            ];
        }

        return $data;
    }

    /**
     * @return array{totals: array<string, int>, revenue: int, by_doctor: Collection, series: array}
     */
    public function range(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = $this->settings->timezone();
        $start = $from->setTimezone($tz)->startOfDay()->utc();
        $end = $to->setTimezone($tz)->endOfDay()->utc();

        $base = fn () => $this->appts()->whereBetween('appointments.starts_at', [$start, $end]);

        $byStatus = $base()->select('appointments.status', DB::raw('count(*) as c'))->groupBy('appointments.status')->pluck('c', 'status');

        $totals = ['total' => (int) $byStatus->sum()];
        foreach (AppointmentStatus::cases() as $status) {
            $totals[$status->value] = (int) ($byStatus[$status->value] ?? 0);
        }

        $revenue = (int) $base()->where('appointments.payment_status', PaymentStatus::Paid->value)->sum('fee_amount');

        $byDoctor = $base()
            ->select('appointments.doctor_id',
                DB::raw('count(*) as total'),
                DB::raw("sum(appointments.status = 'completed') as completed"),
                DB::raw("sum(appointments.status = 'cancelled') as cancelled"),
                DB::raw("sum(appointments.status = 'no_show') as no_show"),
                DB::raw("sum(case when appointments.payment_status = 'paid' then appointments.fee_amount else 0 end) as revenue"))
            ->groupBy('appointments.doctor_id')
            ->with('doctor:id,name')
            ->orderByDesc('total')
            ->get();

        return [
            'totals' => $totals,
            'revenue' => $revenue,
            'by_doctor' => $byDoctor,
            'series' => $this->dailyBookings($from->setTimezone($tz)->startOfDay(), $to->setTimezone($tz)->endOfDay()),
        ];
    }

    /** Bookings per local day, including zero days, so charts have a continuous axis. */
    public function dailyBookings(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = $this->settings->timezone();

        $counts = $this->appts()
            ->whereBetween('starts_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [AppointmentStatus::Rescheduled->value, AppointmentStatus::Expired->value])
            ->get(['starts_at'])
            ->countBy(fn ($a) => $a->starts_at->setTimezone($tz)->toDateString());

        $series = [];
        for ($d = $from->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $series[] = ['date' => $d->toDateString(), 'label' => $d->format('j M'), 'count' => (int) ($counts[$d->toDateString()] ?? 0)];
        }

        return $series;
    }
}
