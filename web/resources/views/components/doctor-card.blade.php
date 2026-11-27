@props(['doctor', 'next' => null, 'currency' => 'INR'])
{{-- Public doctor card. Only fields the public doctors API already exposes; no ratings or review counts (none are collected). --}}
@php
    $photo = $doctor->profile_photo ? \Illuminate\Support\Facades\Storage::disk('public')->url($doctor->profile_photo) : null;
    $fee = $doctor->consultation_fee > 0 ? $currency.' '.number_format($doctor->consultation_fee) : 'Free';
    $initials = collect(preg_split('/\s+/', trim(preg_replace('/^(Dr\.?)\s+/i', '', $doctor->user->name))))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<article class="flex h-full flex-col rounded-2xl border border-line bg-white p-4 shadow-card transition duration-200 hover:-translate-y-1 hover:shadow-lift">
    <div class="flex items-start gap-3">
        @if ($photo)
            <img src="{{ $photo }}" alt="" class="h-[72px] w-[72px] shrink-0 rounded-xl object-cover" loading="lazy">
        @else
            <span class="flex h-[72px] w-[72px] shrink-0 items-center justify-center rounded-xl bg-brand-100 text-xl font-semibold text-brand-800" aria-hidden="true">{{ $initials }}</span>
        @endif
        <div class="min-w-0">
            <h3 class="truncate text-[0.95rem] font-semibold text-navy"><a href="{{ route('doctors.show', $doctor->user_id) }}" class="hover:text-brand-700 focus-visible:underline">{{ $doctor->displayName() }}</a></h3>
            <p class="truncate text-sm font-medium text-brand-700">{{ $doctor->specialty->name }}</p>
            @if ($doctor->qualifications)<p class="mt-0.5 truncate text-xs text-ink-muted">{{ $doctor->qualifications }}</p>@endif
            <p class="mt-1 flex items-center gap-1 text-xs font-medium text-ink-soft"><x-icon name="badge-check" class="h-3.5 w-3.5 text-brand-700" /> {{ $doctor->experience_years }} yrs experience</p>
        </div>
    </div>
    <p class="mt-3 flex items-center gap-2 text-xs text-ink-muted tnum">{{ $doctor->duration_minutes }} min session <span aria-hidden="true">·</span> {{ $fee }}</p>
    <p class="mt-2 flex items-center gap-2 text-xs font-medium {{ $next ? 'text-emerald-700' : 'text-ink-muted' }}">
        <span class="h-2 w-2 rounded-full {{ $next ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
        {{ $next ? ($next === 'Today' || $next === 'Tomorrow' ? 'Available '.$next : 'Next: '.$next) : 'See profile' }}
    </p>
    <div class="mt-auto pt-4"><a href="{{ route('doctors.show', $doctor->user_id) }}" class="btn-outline min-h-[40px] w-full text-[0.85rem]">Book Appointment</a></div>
</article>
