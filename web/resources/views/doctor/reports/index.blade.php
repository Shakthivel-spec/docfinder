@extends('layouts.app')
@section('title', 'Reports')

@section('content')
    <x-page-header title="Consultation reports" />

    <x-filter-bar :reset="route('doctor.reports.index')" :active="collect($filters)->filter()->count()">
        <x-select name="period" label="Period" :options="['all' => 'All time', 'today' => 'Today', 'week' => 'Last 7 days', 'month' => 'Last 30 days']" :value="$filters['period'] ?? null" placeholder="All time" />
        <x-field name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-field name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Patient, diagnosis or reference" />
        <x-select name="sort" label="Order" :options="['newest' => 'Newest first', 'oldest' => 'Oldest first']" :value="$filters['sort'] ?? 'newest'" />
    </x-filter-bar>

    @if ($notes->isEmpty())
        <x-empty-state icon="document" title="No reports yet" text="Notes you write during or after a consultation appear here, by date." />
    @else
        @php($lastDay = null)
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Date</th><th>Patient</th><th>Diagnosis</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($notes as $n)
                        <tr>
                            <td class="whitespace-nowrap">{{ $n->consultation_date->setTimezone($timezone)->format('D j M Y, g:i A') }}</td>
                            <td class="font-medium text-ink">{{ $n->patient->name }}</td>
                            <td class="max-w-xs truncate">{{ $n->diagnosis ?: '—' }}</td>
                            <td><span class="badge {{ $n->status === 'final' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">{{ $n->status === 'final' ? 'Final' : 'Draft' }}</span></td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('doctor.reports.show', $n->id) }}" class="btn-secondary btn-sm">Open</a>
                                <a href="{{ route('doctor.reports.pdf', $n->id) }}" class="btn-ghost btn-sm">PDF</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$notes" />
    @endif
@endsection
