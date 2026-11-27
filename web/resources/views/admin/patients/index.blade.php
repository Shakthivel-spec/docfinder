@extends('layouts.app')
@section('title', 'Patients')

@section('content')
    <x-page-header title="Patients">
        <a data-modal href="{{ route('admin.patients.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add patient</a>
    </x-page-header>

    <x-filter-bar :reset="route('admin.patients.index')" :active="collect($filters)->filter()->count()">
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name, email or phone" class="lg:col-span-2" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive', 'invited' => 'Invited']" :value="$filters['status'] ?? null" placeholder="All" />
    </x-filter-bar>

    @if ($patients->isEmpty())
        <x-empty-state icon="users" title="No patients found" text="Patients appear here when they sign up in the app, or when you add one." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Patient</th><th>Registered</th><th>Appointments</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($patients as $p)
                        <tr>
                            <td><a href="{{ route('admin.patients.show', $p) }}" class="flex items-center gap-3"><x-avatar :name="$p->name" size="h-9 w-9 text-xs" /><span><span class="block font-medium text-ink">{{ $p->name }}</span><span class="block text-xs text-ink-muted">{{ $p->email }}</span></span></a></td>
                            <td>{{ $p->created_at->setTimezone($timezone)->format('j M Y') }}</td>
                            <td>{{ $p->patient_appointments_count }}</td>
                            <td><x-status-badge :status="$p->status" /></td>
                            <td class="text-right"><a href="{{ route('admin.patients.show', $p) }}" class="btn-secondary btn-sm">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$patients" />
    @endif
@endsection
