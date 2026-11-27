@extends('layouts.app')
@section('title', 'Specialties')

@section('content')
    <x-page-header title="Specialties">
        <a data-modal href="{{ route('admin.specialties.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add specialty</a>
    </x-page-header>

    @if ($specialties->isEmpty())
        <x-empty-state icon="tag" title="No specialties yet" text="Create the categories your doctors will be listed under."><a data-modal href="{{ route('admin.specialties.create') }}" class="btn-primary">Add specialty</a></x-empty-state>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Name</th><th>Description</th><th>Doctors</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($specialties as $s)
                        <tr>
                            <td><span class="flex items-center gap-3 font-medium text-ink"><span class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><x-icon :name="$s->icon ?? 'stethoscope'" class="h-5 w-5" /></span>{{ $s->name }}</span></td>
                            <td class="max-w-xs truncate">{{ $s->description }}</td>
                            <td>{{ $s->doctor_profiles_count }}</td>
                            <td><span class="badge {{ $s->isActive() ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ ucfirst($s->status) }}</span></td>
                            <td class="text-right">
                                <a data-modal href="{{ route('admin.specialties.edit', $s) }}" class="btn-ghost btn-sm">Edit</a>
                                <x-confirm-form :action="route('admin.specialties.destroy', $s)" method="DELETE" :title="'Remove '.$s->name.'?'"
                                    :message="$s->doctor_profiles_count ? 'Doctors are assigned to this specialty, so it will be archived (hidden from patients) rather than deleted.' : 'This permanently deletes the specialty.'"
                                    confirm="Remove" trigger="Remove" trigger-class="btn-ghost btn-sm !text-rose-600" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
