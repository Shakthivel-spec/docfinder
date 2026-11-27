@extends('layouts.app')
@section('title', 'Appointments')

@section('content')
    <x-page-header title="Appointments" :subtitle="'Times in '.$timezone" />

    <x-filter-bar :reset="route('admin.appointments.index')" :active="collect($filters)->filter()->count()">
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Reference, patient, doctor" class="lg:col-span-2" />
        <x-select name="doctor_id" label="Doctor" :options="$doctors->pluck('name', 'id')->all()" :value="$filters['doctor_id'] ?? null" placeholder="All" />
        <x-select name="status" label="Status" :options="collect(\App\Enums\AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="All" />
        <x-select name="payment_status" label="Payment" :options="collect(\App\Enums\PaymentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['payment_status'] ?? null" placeholder="All" />
        <x-field name="from" type="date" label="From" :value="$filters['from'] ?? null" />
        <x-field name="to" type="date" label="To" :value="$filters['to'] ?? null" />
    </x-filter-bar>

    @if ($appointments->isEmpty())
        <x-empty-state icon="calendar" title="No appointments match" text="Try widening the date range or clearing filters." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Reference</th><th>When</th><th>Patient</th><th>Doctor</th><th>Status</th><th>Payment</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($appointments as $a)
                        <tr>
                            <td class="font-mono text-xs">{{ $a->reference }}</td>
                            <td>{{ $a->startsAtLocal()->format('j M Y, g:i A') }}</td>
                            <td>{{ $a->patient->name }}</td>
                            <td>{{ $a->doctor->name }}</td>
                            <td><x-status-badge :status="$a->status" /></td>
                            <td><x-status-badge :status="$a->payment_status" /></td>
                            <td class="space-x-1 whitespace-nowrap text-right">
                                @if (auth()->user()->isSuperAdmin() && $a->status === \App\Enums\AppointmentStatus::Confirmed)<a data-modal href="{{ route('admin.appointments.time.edit', $a) }}" class="btn-ghost btn-sm">Change time</a>@endif
                                <a href="{{ route('admin.appointments.show', $a) }}" class="btn-secondary btn-sm">Open</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$appointments" />
    @endif
@endsection
