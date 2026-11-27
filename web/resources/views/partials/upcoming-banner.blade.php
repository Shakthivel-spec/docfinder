{{-- "Your appointment is coming up": shown to patients and doctors for their next appointment within the hour (or one in progress).
     The countdown runs in the browser from the server's seconds-until value; the buttons follow the real join window. --}}
@php($b = \App\Support\UpcomingBanner::for(auth()->user()))
@if ($b)
    <section class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-brand-200 bg-brand-50 p-4" role="status" aria-label="Upcoming appointment" data-upcoming-banner
             x-data="{ s: {{ $b['seconds_until'] }}, tick() { this.s -= 1 }, init() { setInterval(() => this.tick(), 1000) },
                       get label() { return this.s <= 0 ? 'now' : (this.s < 90 ? 'in less than a minute' : 'in ' + Math.ceil(this.s / 60) + ' minutes') } }">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white text-brand-700 ring-1 ring-brand-100"><x-icon name="video" class="h-5 w-5" /></span>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-ink">
                @if ($b['in_progress'])
                    Your consultation with {{ $b['with'] }} is in progress
                @else
                    Your appointment with {{ $b['with'] }} starts <span x-text="label">soon</span>
                @endif
            </p>
            <p class="text-xs text-ink-soft">{{ $b['appointment']->startsAtLocal()->format('D, j M') }}, {{ $b['starts_label'] }} · {{ $b['appointment']->reference }}@if ($b['checked_in']) · <span class="font-medium text-emerald-700">You are checked in</span>@endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($b['can_check_in'])
                <form method="POST" action="{{ $b['check_in_url'] }}" data-once>@csrf<button class="btn-primary btn-sm">Join consultation</button></form>
            @elseif ($b['window_open'])
                <a href="{{ $b['url'] }}" class="btn-primary btn-sm">Join consultation</a>
            @endif
            <a href="{{ $b['url'] }}" class="btn-secondary btn-sm">View details</a>
        </div>
    </section>
@endif
