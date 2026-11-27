@extends('layouts.site')
@section('title', 'Your booking')

@section('content')
@php
    use App\Enums\AppointmentStatus as S;
    $start = $a->startsAtFor(null)->setTimezone($timezone);
    $doctorName = $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name;
    $paid = $a->payment_status === \App\Enums\PaymentStatus::Paid;
    [$tone, $icon, $title, $text] = match (true) {
        $a->status === S::Confirmed || $a->status === S::InProgress || $a->status === S::Completed => ['emerald', 'circle-check', 'Booking confirmed', 'We emailed you the details. Join your video consultation from the app a few minutes before the start time.'],
        $a->status === S::PendingPayment => ['amber', 'clock', 'Waiting for payment', 'Your slot is held for a short time. It is confirmed only after your payment goes through.'],
        $a->status === S::Cancelled => ['rose', 'circle-x', 'Booking cancelled', 'This booking was cancelled.'],
        $a->status === S::Expired => ['rose', 'clock', 'This slot was released', 'The time to pay ran out, so the slot was released. You were not charged for a booking we could not confirm. Please book again.'],
        default => ['slate', 'info', $a->status->label(), ''],
    };
@endphp
<section class="bg-tint">
    <div class="mx-auto max-w-2xl px-5 py-10 sm:px-8">
        <div class="alert-info mb-4 !bg-{{ $tone }}-50"><x-icon :name="$icon" class="h-5 w-5 shrink-0" /><div><p class="font-semibold">{{ $title }}</p><p class="text-sm">{{ $text }}</p></div></div>
        <x-flash />

        <div class="card-float p-6">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Reference</dt><dd class="font-mono font-semibold text-navy">{{ $a->reference }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Doctor</dt><dd class="text-right font-medium text-navy">{{ $doctorName }}@if ($a->hospital)<span class="block text-xs font-normal text-ink-soft">{{ $a->hospital->name }}</span>@endif</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">When</dt><dd class="text-right font-medium text-navy">{{ $start->format('D, j M Y') }}, {{ $start->format('g:i A T') }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Type</dt><dd class="text-navy">{{ $a->mode->label() }} · {{ $a->duration_minutes }} min</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-ink-soft">Fee</dt><dd class="text-navy">{{ $a->fee_amount ? $a->currency.' '.number_format($a->fee_amount) : 'Free' }}@if ($a->fee_amount) · {{ $paid ? 'Paid' : $a->payment_status->label() }}@endif</dd></div>
            </dl>

            @if ($a->status === S::PendingPayment)
                @if ($payable)
                    <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('booking.pay', $a) }}" class="mt-6" data-once>@csrf
                        <button class="btn-primary btn-lg w-full"><x-icon name="credit-card" class="h-5 w-5" /> {{ $a->payments->isNotEmpty() ? 'Try payment again' : 'Pay now' }} · {{ $a->currency }} {{ number_format($a->fee_amount) }}</button>
                    </form>
                    <p class="mt-3 text-center text-xs text-ink-muted">Payments are processed securely by PhonePe.</p>
                @else
                    <p class="mt-6 text-sm text-ink-soft">Online payments are not available right now. Please try again a little later.</p>
                @endif
                @if ($a->expires_at)<p class="mt-2 text-center text-xs text-ink-muted">Held until {{ $a->expires_at->setTimezone($timezone)->format('g:i A') }}.</p>@endif
            @endif
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
            <a href="{{ route('home') }}" class="font-medium text-brand-700 hover:underline">Back to the website</a>
            <a href="{{ route('download') }}" class="btn-secondary btn-sm"><x-icon name="smartphone" class="h-4 w-4" /> Get the app to join the call</a>
        </div>
    </div>
</section>
@endsection
