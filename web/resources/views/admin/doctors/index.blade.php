@extends('layouts.app')
@section('title', 'Doctors')

@section('content')
    <x-page-header title="Doctors">
        <a data-modal href="{{ route('admin.doctors.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add doctor</a>
    </x-page-header>

    <x-filter-bar :reset="route('admin.doctors.index')" :active="collect($filters)->filter()->count()">
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name or email" />
        <x-select name="specialty_id" label="Specialty" :options="$specialties->pluck('name', 'id')->all()" :value="$filters['specialty_id'] ?? null" placeholder="All" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive', 'invited' => 'Invited (not activated)']" :value="$filters['status'] ?? null" placeholder="All" />
    </x-filter-bar>

    @if ($doctors->isEmpty())
        <x-empty-state icon="stethoscope" title="No doctors found" text="Add a doctor and we'll email them a secure activation link.">
            <a data-modal href="{{ route('admin.doctors.create') }}" class="btn-primary">Add doctor</a>
        </x-empty-state>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Doctor</th><th>Specialty</th><th>Fee</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($doctors as $d)
                        <tr>
                            <td>
                                <a href="{{ route('admin.doctors.show', $d) }}" class="flex items-center gap-3">
                                    <x-avatar :name="$d->name" size="h-9 w-9 text-xs" />
                                    <span><span class="block font-medium text-ink">{{ $d->name }}</span><span class="block text-xs text-ink-muted">{{ $d->email }}</span></span>
                                </a>
                            </td>
                            <td>{{ $d->doctorProfile?->specialty?->name ?? '—' }}</td>
                            <td>{{ $d->doctorProfile ? number_format($d->doctorProfile->consultation_fee) : '—' }}</td>
                            <td><x-status-badge :status="$d->status" /></td>
                            <td class="text-right">
                                <a data-modal href="{{ route('admin.doctors.edit', $d) }}" class="btn-ghost btn-sm">Edit</a>
                                <a href="{{ route('admin.doctors.show', $d) }}" class="btn-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$doctors" />
    @endif
@endsection
