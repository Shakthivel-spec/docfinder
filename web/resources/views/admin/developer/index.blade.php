@extends('layouts.app')
@section('title', 'Developer')

@php
    $badge = fn (string $s) => match ($s) {
        'ok' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'warn' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'fail' => 'bg-rose-50 text-rose-700 ring-rose-200',
        default => 'bg-slate-100 text-slate-600 ring-slate-200',
    };
    $word = fn (string $s) => ['ok' => 'OK', 'warn' => 'Attention', 'fail' => 'Problem', 'off' => 'Off'][$s] ?? $s;
@endphp

@section('content')
    <x-page-header title="Developer control panel">
        <span class="badge {{ $badge($overall) }}">System: {{ $word($overall) }}</span>
    </x-page-header>
    <p class="-mt-2 mb-6 max-w-3xl text-sm text-ink-muted">Technical status for the platform operator. Credentials are masked and never shown in full. Patients, doctors and hospital admins cannot see this page.</p>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Server errors (24 h)" :value="$errors24h" icon="exclamation" :href="route('admin.developer.logs', 'errors')" />
        <x-stat-card label="Payment problems (24 h)" :value="$failedPayments24h" icon="credit-card" :href="route('admin.developer.logs', 'payments')" />
        <x-stat-card label="Webhook log" value="View" icon="document" :href="route('admin.developer.logs', 'webhooks')" />
        <x-stat-card label="Notification delivery" value="View" icon="bell" :href="route('admin.developer.logs', 'notifications')" />
    </div>

    @if ($problems)
        <section class="alert-warn mb-6" role="alert" aria-label="Active alerts">
            <x-icon name="exclamation" class="h-5 w-5 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ count($problems) }} {{ \Illuminate\Support\Str::plural('alert', count($problems)) }} need attention</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm">@foreach ($problems as $p)<li><strong>{{ $p['title'] }}.</strong> {{ $p['message'] }}</li>@endforeach</ul>
                <p class="mt-1 text-xs text-ink-soft">These are also pushed to platform administrators (at most once an hour each).</p>
            </div>
        </section>
    @endif

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <section class="card-pad"><h2 class="section-title mb-4">Server errors per hour (last 24 h)</h2><x-bar-chart :series="$errorsHourly" unit="errors" period="hour" height="h-32" /></section>
        <section class="card-pad"><h2 class="section-title mb-4">Failed payment gateway calls per hour (last 24 h)</h2><x-bar-chart :series="$paymentsHourly" unit="failures" period="hour" height="h-32" /></section>
    </div>

    <div class="mb-6 flex flex-wrap gap-3">
        @foreach (['agora' => 'Agora video', 'phonepe' => 'PhonePe', 'fcm' => 'Firebase push', 'mail' => 'e-mail (to me)'] as $key => $label)
            <form method="POST" action="{{ route('admin.developer.test', $key) }}">@csrf<button class="btn-secondary btn-sm"><x-icon name="refresh" class="h-4 w-4" /> Test {{ $label }}</button></form>
        @endforeach
        <a href="{{ route('admin.developer.logs', 'jobs') }}" class="btn-secondary btn-sm">Failed jobs</a>
        <a href="{{ route('admin.audit.index') }}" class="btn-secondary btn-sm">Activity log</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($report as $section => $rows)
            <section class="card-pad">
                <h2 class="section-title mb-3">{{ $section }}</h2>
                <ul class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        <li class="flex items-start justify-between gap-4 py-2.5">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-ink">{{ $row['label'] }}</p>
                                <p class="mt-0.5 break-words text-xs text-ink-soft">{{ $row['detail'] }}</p>
                            </div>
                            <span class="badge shrink-0 {{ $badge($row['status']) }}">{{ $word($row['status']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
@endsection
