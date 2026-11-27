@extends('layouts.app')
@section('title', 'Hospitals')

@section('content')
    <x-page-header title="Hospitals">
        <a data-modal href="{{ route('admin.hospitals.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add hospital</a>
    </x-page-header>

    @if ($hospitals->isEmpty())
        <x-empty-state icon="hospital" title="No hospitals yet" text="Create a hospital and its first administrator."><a data-modal href="{{ route('admin.hospitals.create') }}" class="btn-primary">Add hospital</a></x-empty-state>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Hospital</th><th>Plan</th><th>Doctors</th><th>Admins</th><th>Appointments</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($hospitals as $h)
                        <tr>
                            <td><span class="block font-medium text-ink">{{ $h->name }}</span><span class="block text-xs text-ink-muted">{{ collect([$h->city, $h->email])->filter()->implode(' · ') }}</span></td>
                            <td><span class="block">{{ $h->plan?->name ?? 'No plan' }}</span><span class="block text-xs text-ink-muted">{{ ucfirst($h->subscription_status) }}{{ $h->subscription_ends_at ? ' until '.$h->subscription_ends_at->format('j M Y') : '' }}</span></td>
                            <td>{{ $h->doctors_count }}{{ $h->plan?->max_doctors ? ' / '.$h->plan->max_doctors : '' }}</td>
                            <td>{{ $h->admins_count }}</td>
                            <td>{{ $h->appointments_count }}</td>
                            <td><span class="badge {{ $h->status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-rose-50 text-rose-700 ring-rose-200' }}">{{ ucfirst($h->status) }}</span></td>
                            <td class="text-right">
                                <a data-modal href="{{ route('admin.hospitals.edit', $h) }}" class="btn-ghost btn-sm">Edit</a>
                                <x-confirm-form :action="route('admin.hospitals.toggle', $h)" :title="($h->status === 'active' ? 'Deactivate ' : 'Activate ').$h->name.'?'"
                                    :message="$h->status === 'active' ? 'It will stop taking bookings and its doctors will be hidden from patients. Existing appointments are kept.' : 'It will take bookings again.'"
                                    :confirm="$h->status === 'active' ? 'Deactivate' : 'Activate'" :trigger="$h->status === 'active' ? 'Deactivate' : 'Activate'" :trigger-class="'btn-ghost btn-sm '.($h->status === 'active' ? '!text-rose-600' : '')" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
