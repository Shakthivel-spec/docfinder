@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
    <x-page-header title="Notifications" />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card-pad"><p class="text-sm text-ink-soft">In-app</p><p class="mt-1 font-semibold text-emerald-700">Always on</p></div>
        <div class="card-pad"><p class="text-sm text-ink-soft">Email</p><p class="mt-1 font-semibold {{ $channels['mail'] ? 'text-emerald-700' : 'text-slate-500' }}">{{ $channels['mail'] ? 'Enabled' : 'Disabled (NOTIFY_MAIL_ENABLED)' }}</p>
            <p class="mt-1 text-xs text-ink-muted">Mailer: {{ config('mail.default') }}{{ config('mail.default') === 'log' ? ' (messages are written to the log, not delivered)' : '' }}</p></div>
        <div class="card-pad"><p class="text-sm text-ink-soft">Push (FCM)</p><p class="mt-1 font-semibold {{ $channels['fcm'] ? 'text-emerald-700' : 'text-amber-700' }}">{{ $channels['fcm'] ? 'Enabled' : 'Pending configuration' }}</p>
            @unless ($channels['fcm'])<p class="mt-1 text-xs text-ink-muted">Set FCM_ENABLED, FCM_PROJECT_ID and FCM_CREDENTIALS.</p>@endunless</div>
    </div>

    <section class="mb-10">
        <h2 class="section-title mb-3">Email templates</h2>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Event</th><th>Subject</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($templates as $t)
                        <tr>
                            <td class="font-medium text-ink">{{ $t->name }}</td>
                            <td class="max-w-sm truncate">{{ $t->subject }}</td>
                            <td><span class="badge {{ $t->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ $t->is_active ? 'Custom active' : 'Using default' }}</span></td>
                            <td class="text-right"><a data-modal href="{{ route('admin.notifications.edit', $t) }}" class="btn-secondary btn-sm">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section>
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <h2 class="section-title">Delivery log</h2>
            <form method="GET" x-data="{ open: {{ collect($filters)->filter()->isNotEmpty() ? 'true' : 'false' }} }" class="flex flex-wrap items-end justify-end gap-2">
                <button type="button" class="btn-secondary" @click="open = !open" :aria-expanded="open"><x-icon name="filter" class="h-4 w-4" /> Filters</button>
                <div x-show="open" x-cloak class="flex flex-wrap items-end gap-2">
                    <x-select name="channel" :options="['mail' => 'Email', 'database' => 'In-app', 'fcm' => 'Push']" :value="$filters['channel'] ?? null" placeholder="All channels" />
                    <x-select name="status" :options="['sent' => 'Sent', 'failed' => 'Failed']" :value="$filters['status'] ?? null" placeholder="All statuses" />
                    <button class="btn-primary">Apply</button>
                </div>
            </form>
        </div>
        @if ($logs->isEmpty())
            <x-empty-state icon="mail" title="No deliveries logged yet" text="Booking confirmations and reminders will be logged here." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>When</th><th>Recipient</th><th>Notification</th><th>Channel</th><th>Result</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($logs as $log)
                            <tr>
                                <td>{{ $log->created_at->setTimezone($timezone)->format('j M, g:i A') }}</td>
                                <td>{{ $log->user?->name ?? '—' }}</td>
                                <td class="text-xs">{{ str($log->notification)->after(':') }}</td>
                                <td>{{ $log->channel }}</td>
                                <td>
                                    @if ($log->status === 'sent')<span class="badge bg-emerald-50 text-emerald-700 ring-emerald-200">Sent</span>
                                    @else<span class="badge bg-rose-50 text-rose-700 ring-rose-200" title="{{ $log->error }}">{{ ucfirst($log->status) }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$logs" />
        @endif
    </section>
@endsection
