@extends('layouts.app')
@section('title', 'Support requests')

@section('content')
    <x-page-header title="Support requests" :subtitle="$unreadCount ? $unreadCount.' with something new' : 'Patients and doctors asking for help with appointments'" />

    <x-filter-bar :reset="route('admin.support.index')" :active="collect($filters)->filter()->count()">
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Request or appointment reference, name" class="lg:col-span-2" />
        <x-select name="status" label="Status" :options="\App\Models\SupportRequest::STATUSES" :value="$filters['status'] ?? null" placeholder="All" />
        <x-select name="category" label="Category" :options="\App\Models\SupportRequest::CATEGORIES" :value="$filters['category'] ?? null" placeholder="All" />
        <x-field name="patient" label="Patient" :value="$filters['patient'] ?? ''" placeholder="Name" />
        <x-field name="doctor" label="Doctor" :value="$filters['doctor'] ?? ''" placeholder="Name" />
        <x-select name="assigned" label="Assigned" :options="['me' => 'To me', 'none' => 'Unassigned']" :value="$filters['assigned'] ?? null" placeholder="Anyone" />
    </x-filter-bar>

    @if ($requests->isEmpty())
        <x-empty-state icon="message-square" title="No support requests" text="Requests from patients and doctors appear here." />
    @else
        <div class="table-wrap" data-support-table>
            <table class="table">
                <thead><tr><th>Request</th><th>From</th><th>Category</th><th>Appointment</th><th>Status</th><th>Assigned</th><th>Last message</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($requests as $r)
                        @php($unread = $r->staff_read_at === null || $r->messages()->where('sender_type', 'requester')->where('created_at', '>', $r->staff_read_at)->exists())
                        <tr>
                            <td class="whitespace-nowrap font-mono text-xs">@if ($unread)<span class="mr-1 inline-block h-2 w-2 rounded-full bg-brand-600" title="New"></span>@endif{{ $r->reference }}</td>
                            <td>{{ $r->requester->name }} <span class="text-xs text-ink-muted">({{ $r->requester_role }})</span></td>
                            <td>{{ $r->categoryLabel() }}</td>
                            <td class="font-mono text-xs">{{ $r->appointment?->reference ?? '—' }}</td>
                            <td><x-support-status :status="$r->status" /></td>
                            <td>{{ $r->assignee?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-xs text-ink-soft">{{ $r->last_message_at?->setTimezone($timezone)->format('j M, g:i A') }}</td>
                            <td class="text-right"><a href="{{ route('admin.support.show', $r->id) }}" class="btn-secondary btn-sm">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$requests" />
    @endif
@endsection
