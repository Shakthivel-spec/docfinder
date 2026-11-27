@extends('layouts.app')
@section('title', 'Activity log')

@section('content')
    <x-page-header title="Activity log" />

    <x-filter-bar :reset="route('admin.audit.index')" :active="collect($filters)->filter()->count()">
        <x-select name="action" label="Action" :options="$actions->mapWithKeys(fn ($a) => [$a => $a])->all()" :value="$filters['action'] ?? null" placeholder="All actions" />
        <x-field name="q" label="Actor" :value="$filters['q'] ?? ''" placeholder="Name" />
    </x-filter-bar>

    @if ($logs->isEmpty())
        <x-empty-state icon="document" title="Nothing recorded yet" text="Administrative changes will be listed here." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Subject</th><th>Change</th><th>IP</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</td>
                            <td>{{ $log->actor?->name ?? 'System' }}</td>
                            <td><code class="rounded bg-slate-100 px-2 py-0.5 text-xs">{{ $log->action }}</code></td>
                            <td class="text-xs">{{ $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '—' }}</td>
                            <td class="max-w-xs whitespace-normal text-xs text-ink-soft">
                                @if ($log->new_values)
                                    @foreach ($log->new_values as $k => $v)
                                        <span class="block truncate">{{ $k }}: @if (isset($log->old_values[$k]))<s class="text-slate-400">{{ is_scalar($log->old_values[$k]) ? $log->old_values[$k] : json_encode($log->old_values[$k]) }}</s> → @endif{{ is_scalar($v) ? $v : json_encode($v) }}</span>
                                    @endforeach
                                @else — @endif
                            </td>
                            <td class="text-xs">{{ $log->ip_address }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$logs" />
    @endif
@endsection
