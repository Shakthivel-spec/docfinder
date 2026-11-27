@extends('layouts.app')
@section('title', 'Reports')

@section('content')
    <x-page-header title="Reports" />

    @php($active = collect($filters)->filter()->count())
    <x-filter-bar :reset="route('admin.reports.index')" :active="$active" apply="Apply">
        <x-field name="from" type="date" label="From" :value="$from" />
        <x-field name="to" type="date" label="To" :value="$to" />
        @if ($hospitals->isNotEmpty())
            <x-select name="hospital_id" label="Hospital" :options="$hospitals->pluck('name', 'id')->all()" :value="$filters['hospital_id'] ?? null" placeholder="All hospitals" />
        @endif
        <x-select name="doctor_id" label="Doctor" :options="$doctors->pluck('name', 'id')->all()" :value="$filters['doctor_id'] ?? null" placeholder="All doctors" />
        <x-select name="status" label="Appointment status" :options="collect(\App\Enums\AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="Any status" />
        @if ($paymentsEnabled)
            <x-select name="payment_status" label="Payment" :options="collect(\App\Enums\PaymentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['payment_status'] ?? null" placeholder="Any payment status" />
        @endif
        <div class="flex items-end"><a href="{{ route('admin.reports.index', array_filter(['from' => $from, 'to' => $to, 'export' => 'csv'] + $filters)) }}" class="btn-secondary w-full"><x-icon name="download" class="h-4 w-4" /> Export CSV</a></div>
    </x-filter-bar>

    @php($t = $report['totals'])
    <div class="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Total bookings" :value="number_format($t['total'])" icon="calendar" />
        <x-stat-card label="Completed" :value="number_format($t['completed'])" icon="check" :hint="$t['total'] ? round($t['completed'] / $t['total'] * 100).'% of bookings' : null" />
        <x-stat-card label="Cancelled" :value="number_format($t['cancelled'])" icon="x" :hint="$t['total'] ? round($t['cancelled'] / $t['total'] * 100).'% of bookings' : null" />
        <x-stat-card label="No-shows" :value="number_format($t['no_show'])" icon="exclamation" />
        @if ($paymentsEnabled)
            <x-stat-card label="Revenue (paid)" :value="$currency.' '.number_format($report['revenue'])" icon="credit-card" />
        @endif
    </div>

    <section class="mb-8 card-pad">
        <h2 class="section-title">Bookings per day</h2>
        @php($max = max(1, collect($report['series'])->max('count')))
        <div class="mt-5 flex h-36 items-end gap-1" role="img" aria-label="Bar chart of bookings per day">
            @foreach ($report['series'] as $day)
                <div class="group relative flex flex-1 flex-col justify-end"><div class="w-full rounded-t bg-brand-500/80 group-hover:bg-brand-600" style="height: {{ max(2, $day['count'] / $max * 100) }}%"></div>
                    <span class="pointer-events-none absolute -top-7 left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded bg-slate-900 px-2 py-1 text-xs text-white group-hover:block">{{ $day['label'] }}: {{ $day['count'] }}</span></div>
            @endforeach
        </div>
    </section>

    <section>
        <h2 class="section-title mb-3">By doctor</h2>
        @if ($report['by_doctor']->isEmpty())
            <x-empty-state icon="chart" title="No appointments in this period" text="Choose a wider date range." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Doctor</th><th>Total</th><th>Completed</th><th>Cancelled</th><th>No-show</th>@if ($paymentsEnabled)<th>Revenue</th>@endif</tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report['by_doctor'] as $row)
                            <tr><td class="font-medium text-ink">{{ $row->doctor->name ?? 'Unknown' }}</td><td>{{ $row->total }}</td><td>{{ $row->completed }}</td><td>{{ $row->cancelled }}</td><td>{{ $row->no_show }}</td>@if ($paymentsEnabled)<td>{{ $currency }} {{ number_format($row->revenue) }}</td>@endif</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
