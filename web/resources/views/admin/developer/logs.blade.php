@extends('layouts.app')
@section('title', $tabs[$tab])

@php
    $ok = 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    $bad = 'bg-rose-50 text-rose-700 ring-rose-200';
    $local = fn ($d) => $d ? \Carbon\CarbonImmutable::instance($d)->setTimezone($timezone)->format('j M Y, g:i:s A') : '—';
@endphp

@section('content')
    <x-page-header :title="$tabs[$tab]">
        <a href="{{ route('admin.developer.index') }}" class="btn-secondary btn-sm"><x-icon name="arrow-left" class="h-4 w-4" /> Developer</a>
    </x-page-header>

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Log type">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('admin.developer.logs', $key) }}" @class(['btn-sm', 'btn-primary' => $key === $tab, 'btn-secondary' => $key !== $tab])>{{ $label }}</a>
        @endforeach
    </nav>

    <x-filter-bar :reset="route('admin.developer.logs', $tab)" :active="collect($filters)->filter()->count()">
        <x-field name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Reference, text, order id…" />
        @if ($tab === 'errors')
            <x-select name="status" label="Channel" :options="['api' => 'API', 'web' => 'Web', 'console' => 'Console']" :value="$filters['status'] ?? null" placeholder="All" />
        @elseif ($tab === 'payments')
            <x-select name="status" label="Result" :options="['ok' => 'Succeeded', 'failed' => 'Failed']" :value="$filters['status'] ?? null" placeholder="All" />
        @elseif ($tab === 'notifications')
            <x-select name="status" label="Status" :options="['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped']" :value="$filters['status'] ?? null" placeholder="All" />
        @endif
        @if ($tab !== 'jobs')
            <x-field name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
            <x-field name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        @endif
    </x-filter-bar>

    @if ($rows->isEmpty())
        <x-empty-state icon="document" title="Nothing here" text="No entries match these filters." />
    @else
        <div class="table-wrap">
            <table class="table">
                @if ($tab === 'errors')
                    <thead><tr><th>When</th><th>Reference</th><th>Where</th><th>Exception</th><th>Message (scrubbed)</th><th>User</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap text-xs">{{ $local($r->created_at) }}</td>
                                <td><code class="rounded bg-slate-100 px-2 py-0.5 text-xs">{{ $r->reference }}</code></td>
                                <td class="text-xs"><span class="badge bg-slate-100 text-slate-600 ring-slate-200">{{ $r->channel }}</span> {{ $r->method }} {{ $r->path }}<br><span class="text-ink-muted">{{ $r->location }}</span></td>
                                <td class="text-xs">{{ class_basename($r->exception_class) }}<br><span class="text-ink-muted">HTTP {{ $r->status }}</span></td>
                                <td class="max-w-sm whitespace-normal break-words text-xs text-ink-soft">{{ $r->message }}</td>
                                <td class="text-xs">{{ $r->user_id ? '#'.$r->user_id : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @elseif ($tab === 'payments' || $tab === 'webhooks')
                    <thead><tr><th>When</th><th>Type</th><th>Source</th><th>Result</th><th>Order</th><th>Details</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap text-xs">{{ $local($r->created_at) }}</td>
                                <td><code class="rounded bg-slate-100 px-2 py-0.5 text-xs">{{ $r->type }}</code></td>
                                <td class="text-xs">{{ $r->source }}</td>
                                <td><span class="badge {{ $r->ok ? $ok : $bad }}">{{ $r->ok ? 'OK' : 'Failed' }}</span>@if ($r->http_status) <span class="text-xs text-ink-muted">HTTP {{ $r->http_status }}</span>@endif</td>
                                <td class="text-xs">{{ $r->payment?->merchant_order_id ?? '—' }}</td>
                                <td class="max-w-sm whitespace-normal break-words text-xs text-ink-soft">{{ $r->summary }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @elseif ($tab === 'notifications')
                    <thead><tr><th>When</th><th>User</th><th>Notification</th><th>Channel</th><th>Status</th><th>Error</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap text-xs">{{ $local($r->created_at) }}</td>
                                <td class="text-xs">{{ $r->user?->name ?? '—' }}</td>
                                <td class="text-xs">{{ $r->notification }}</td>
                                <td class="text-xs">{{ $r->channel }}</td>
                                <td><span class="badge {{ $r->status === 'sent' ? $ok : ($r->status === 'failed' ? $bad : 'bg-slate-100 text-slate-600 ring-slate-200') }}">{{ ucfirst($r->status) }}</span></td>
                                <td class="max-w-xs whitespace-normal break-words text-xs text-ink-soft">{{ $r->error }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @else
                    <thead><tr><th>Failed at</th><th>Queue</th><th>Job</th><th>Error (first line)</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap text-xs">{{ $local($r->failed_at) }}</td>
                                <td class="text-xs">{{ $r->queue }}</td>
                                <td class="text-xs">{{ class_basename(json_decode($r->payload, true)['displayName'] ?? '—') }}</td>
                                <td class="max-w-md whitespace-normal break-words text-xs text-ink-soft">{{ \App\Support\ErrorReporter::scrub(strtok((string) $r->exception, "\n") ?: '') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endif
            </table>
        </div>
        <x-pagination :paginator="$rows" />
    @endif
@endsection
