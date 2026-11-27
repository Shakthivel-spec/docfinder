@extends('layouts.app')
@section('title', 'Admin dashboard')

@section('content')
    @php
        $me = auth()->user();
        $can = fn (string $p) => $me->hasPermission($p);
        $pay = $stats['payments'] ?? null;
        $by = $stats['by_status'] ?? [];
        $str = fn ($n, $word) => \Illuminate\Support\Str::plural($word, $n);

        // Things a person has to act on, most urgent first. Only shown when the admin may act on them.
        $attention = collect([
            $stats['invited_doctors'] && $can('manage_doctors') ? ['n' => $stats['invited_doctors'], 'text' => $str($stats['invited_doctors'], 'doctor').' invited, not yet activated', 'href' => route('admin.doctors.index', ['status' => 'invited']), 'cta' => 'Review'] : null,
            $pay && $pay['pending_count'] && $can('manage_payments') ? ['n' => $pay['pending_count'], 'text' => 'pending '.$str($pay['pending_count'], 'payment'), 'href' => route('admin.payments.index'), 'cta' => 'Open payments'] : null,
            $pay && $pay['refund_pending_count'] && $can('manage_payments') ? ['n' => $pay['refund_pending_count'], 'text' => $str($pay['refund_pending_count'], 'refund').' due', 'href' => route('admin.payments.index'), 'cta' => 'Open payments'] : null,
        ])->filter()->values();

        // Status breakdown for the donut: group the eight statuses into five meaningful slices.
        $slices = collect([
            ['label' => 'Completed', 'n' => (int) ($by['completed'] ?? 0), 'color' => '#10b981'],
            ['label' => 'Upcoming', 'n' => (int) (($by['confirmed'] ?? 0) + ($by['pending_payment'] ?? 0) + ($by['in_progress'] ?? 0)), 'color' => '#0ea5e9'],
            ['label' => 'Cancelled', 'n' => (int) (($by['cancelled'] ?? 0) + ($by['expired'] ?? 0)), 'color' => '#f43f5e'],
            ['label' => 'No-show', 'n' => (int) ($by['no_show'] ?? 0), 'color' => '#f97316'],
            ['label' => 'Rescheduled', 'n' => (int) ($by['rescheduled'] ?? 0), 'color' => '#94a3b8'],
        ])->filter(fn ($s) => $s['n'] > 0)->values();
        $sliceTotal = max(1, $slices->sum('n'));
        $offset = 0;
        $apptLink = fn (array $q = []) => $can('manage_appointments') ? route('admin.appointments.index', $q) : null;
    @endphp

    <x-page-header title="Overview" :subtitle="'Times in '.$timezone">
        @if ($can('manage_appointments'))<a href="{{ route('admin.appointments.index') }}" class="btn-secondary"><x-icon name="calendar" class="h-4 w-4" /> All appointments</a>@endif
        @if ($can('manage_doctors'))<a data-modal href="{{ route('admin.doctors.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add doctor</a>@endif
    </x-page-header>

    {{-- Integration status is developer information: only the platform administrator sees it. --}}
    @if (! $videoConfigured && auth()->user()->isSuperAdmin())
        <div class="alert-warn mb-5"><x-icon name="exclamation" class="h-5 w-5 shrink-0" />
            <p><strong>Video provider is not configured.</strong> Bookings work, but patients and doctors cannot join video rooms until the {{ config('doctorapp.video.provider') }} credentials are set in <code>.env</code> (see README).</p></div>
    @endif

    {{-- Needs attention: a slim strip, so a quiet day does not take up room --}}
    <section aria-labelledby="attention-title" class="{{ $attention->isNotEmpty() ? 'mb-5' : '' }}">
        <h2 id="attention-title" class="sr-only">Needs attention</h2>
        @if ($attention->isNotEmpty())
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($attention as $item)
                    <a href="{{ $item['href'] }}" class="flex items-center gap-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 transition hover:bg-amber-100">
                        <span class="stat-value !text-xl text-amber-900">{{ $item['n'] }}</span>
                        <span class="flex-1">{{ $item['text'] }}</span>
                        <span class="inline-flex items-center gap-1 font-semibold">{{ $item['cta'] }}<x-icon name="arrow-right" class="arrow-nudge h-4 w-4" /></span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- KPIs --}}
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6 xl:gap-4">
        <x-stat-card label="Total appointments" :value="$stats['total']" icon="calendar-days" :href="$apptLink()" />
        <x-stat-card label="Upcoming" :value="$stats['upcoming']" icon="clock" hint="{{ $stats['today'] }} today" :href="$apptLink(['from' => now($timezone)->toDateString()])" />
        <x-stat-card label="Completed" :value="$stats['completed']" icon="circle-check" :href="$apptLink(['status' => 'completed'])" />
        <x-stat-card label="Cancelled" :value="$stats['cancelled']" icon="circle-x" :href="$apptLink(['status' => 'cancelled'])" />
        <x-stat-card label="Active doctors" :value="$stats['active_doctors']" icon="stethoscope" :href="$can('manage_doctors') ? route('admin.doctors.index', ['status' => 'active']) : null" />
        <x-stat-card label="Patients" :value="$stats['patients']" icon="users" :href="$can('manage_patients') ? route('admin.patients.index') : null" />
    </div>

    {{-- Trend + breakdown (+ revenue only when payments are on) --}}
    <div class="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 xl:grid-cols-12">
        <section class="card-pad xl:col-span-8" aria-labelledby="chart-title">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 id="chart-title" class="section-title">Appointment trend</h2>
                    <p class="text-caption text-ink-muted">Bookings per day, last 14 days</p>
                </div>
                <p class="text-sm font-semibold text-brand-700 tnum">{{ collect($stats['series'])->sum('count') }} <span class="font-normal text-ink-muted">in total</span></p>
            </div>
            <x-bar-chart :series="$stats['series']" height="h-56" class="mt-5" />
            @if ($pay)
                <dl class="mt-6 grid grid-cols-3 gap-4 border-t border-slate-100 pt-5">
                    <div><dt class="eyebrow">Revenue (paid)</dt><dd class="stat-value mt-1">{{ $pay['currency'].' '.number_format($pay['paid_total']) }}</dd></div>
                    <div><dt class="eyebrow">Pending</dt><dd class="stat-value mt-1">{{ number_format($pay['pending_count']) }}</dd></div>
                    <div><dt class="eyebrow">Refunds due</dt><dd class="stat-value mt-1">{{ number_format($pay['refund_pending_count']) }}</dd></div>
                </dl>
            @endif
        </section>

        <section class="card-pad xl:col-span-4" aria-labelledby="mix-title">
            <h2 id="mix-title" class="section-title">Status breakdown</h2>
            <p class="text-caption text-ink-muted">All appointments by outcome</p>
            @if ($slices->isEmpty())
                <x-empty-state icon="chart" title="No appointments yet" text="The breakdown appears after the first booking." />
            @else
                <div class="mt-5 flex flex-col items-center gap-6 sm:flex-row xl:flex-col 2xl:flex-row">
                    <div class="relative h-44 w-44 shrink-0">
                        <svg viewBox="0 0 36 36" class="h-full w-full -rotate-90" role="img" aria-label="Appointments by status: {{ $slices->map(fn ($s) => $s['label'].' '.$s['n'])->implode(', ') }}">
                            <circle cx="18" cy="18" r="15.9155" fill="none" stroke="#f1f5f9" stroke-width="4" />
                            @foreach ($slices as $s)
                                @php($pct = $s['n'] / $sliceTotal * 100)
                                <circle cx="18" cy="18" r="15.9155" fill="none" stroke="{{ $s['color'] }}" stroke-width="4" stroke-dasharray="{{ round(max(0, $pct - 0.6), 2) }} {{ round(100 - max(0, $pct - 0.6), 2) }}" stroke-dashoffset="{{ -round($offset, 2) }}" />
                                @php($offset += $pct)
                            @endforeach
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="stat-value">{{ $sliceTotal }}</span>
                            <span class="text-caption text-ink-muted">total</span>
                        </div>
                    </div>
                    <ul class="w-full space-y-2.5 text-sm">
                        @foreach ($slices as $s)
                            <li class="flex items-center gap-2.5">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background: {{ $s['color'] }}" aria-hidden="true"></span>
                                <span class="flex-1 text-ink-soft">{{ $s['label'] }}</span>
                                <span class="font-semibold tnum">{{ $s['n'] }}</span>
                                <span class="w-10 text-right text-caption text-ink-muted tnum">{{ round($s['n'] / $sliceTotal * 100) }}%</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    </div>

    {{-- Recent + upcoming --}}
    @if ($can('manage_appointments'))
        <div class="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 xl:grid-cols-12">
            <section class="card overflow-hidden xl:col-span-7" aria-labelledby="latest-title">
                <div class="flex items-center justify-between px-5 pb-3 pt-5 sm:px-6">
                    <h2 id="latest-title" class="section-title">Recent appointments</h2>
                    <a href="{{ route('admin.appointments.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">View all <x-icon name="arrow-right" class="arrow-nudge h-4 w-4" /></a>
                </div>
                @if ($recent->isEmpty())
                    <p class="px-6 pb-6 text-sm text-ink-muted">No bookings yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>Patient</th><th>Doctor</th><th>When</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($recent as $a)
                                    <tr>
                                        <td><a href="{{ route('admin.appointments.show', $a) }}" class="flex items-center gap-2.5 font-medium text-ink hover:text-brand-700"><x-avatar :name="$a->patient->name" size="h-8 w-8 text-xs" />{{ $a->patient->name }}</a></td>
                                        <td>{{ $a->doctor->name }}</td>
                                        <td class="tnum">{{ $a->startsAtLocal()->format('j M, g:i A') }}</td>
                                        <td><x-status-badge :status="$a->status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card-pad xl:col-span-5" aria-labelledby="next-title">
                <h2 id="next-title" class="section-title">Upcoming consultations</h2>
                <p class="text-caption text-ink-muted">The next sessions on the calendar</p>
                @if ($upcomingList->isEmpty())
                    <x-empty-state icon="calendar" title="Nothing scheduled" text="Upcoming consultations will appear here." />
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($upcomingList as $a)
                            @php($t = $a->startsAtLocal())
                            <li>
                                <a href="{{ route('admin.appointments.show', $a) }}" class="flex items-center gap-3 rounded-md border border-transparent p-2.5 transition hover:border-brand-100 hover:bg-paper">
                                    <span class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-md bg-brand-50 text-brand-800 ring-1 ring-brand-100">
                                        <span class="text-[10px] font-semibold uppercase leading-none">{{ $t->format('M') }}</span>
                                        <span class="text-lg font-bold leading-tight tnum">{{ $t->format('j') }}</span>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold">{{ $a->patient->name }}</span>
                                        <span class="block truncate text-caption text-ink-muted">with {{ $a->doctor->name }} · {{ $t->format('g:i A') }}</span>
                                    </span>
                                    <x-status-badge :status="$a->status" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif
@endsection
