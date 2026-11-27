@extends('layouts.app')
@section('title', 'Payments')

@section('content')
    <x-page-header title="Payments" />

    <x-filter-bar :reset="route('admin.payments.index')" :active="collect($filters)->filter()->count()">
        <x-select name="status" label="Payment status" :options="collect(\App\Enums\PaymentStatus::cases())->reject(fn ($s) => $s === \App\Enums\PaymentStatus::NotRequired)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :value="$filters['status'] ?? null" placeholder="All" />
    </x-filter-bar>

    @if ($transactions->isNotEmpty())
        <section class="mb-8">
            <h2 class="section-title mb-3">Online transactions (PhonePe)</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>When</th><th>Appointment</th><th>Patient</th><th>Amount</th><th>Channel</th><th>Payment</th><th>Refund</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($transactions as $t)
                            <tr>
                                <td class="whitespace-nowrap text-xs">{{ $t->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</td>
                                <td><span class="font-mono text-xs">{{ $t->appointment->reference }}</span><span class="block text-xs text-ink-muted">{{ $t->merchant_order_id }}</span></td>
                                <td>{{ $t->appointment->patient->name }}</td>
                                <td>{{ $t->currency }} {{ number_format($t->amount) }}</td>
                                <td class="text-xs">{{ $t->channel === 'web' ? 'Website' : 'App' }}</td>
                                <td><x-status-badge :status="$t->status" />@if ($t->failure_code)<span class="block text-xs text-rose-600">{{ $t->failure_code }}</span>@endif</td>
                                <td class="text-xs">{{ $t->refund_status ? ucfirst($t->refund_status).($t->refund_amount ? ' · '.$t->currency.' '.number_format($t->refund_amount) : '') : '—' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if (auth()->user()->hasPermission('payments.update'))
                                        <form method="POST" action="{{ route('admin.payments.refresh', $t) }}" class="inline">@csrf<button class="btn-ghost btn-sm" title="Ask PhonePe for the latest status">Refresh</button></form>
                                        @if ($t->status === \App\Enums\PaymentStatus::Paid && (! $t->refund_status || $t->refund_status === 'failed'))
                                            <x-confirm-form :action="route('admin.payments.refund', $t)" :title="'Refund '.$t->currency.' '.number_format($t->amount).'?'"
                                                message="The full amount goes back to the patient's original payment method through PhonePe. This cannot be undone."
                                                reason="Reason for the refund" :reason-required="true" confirm="Refund" trigger="Refund" trigger-class="btn-ghost btn-sm !text-rose-600" />
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$transactions" />
        </section>
        <h2 class="section-title mb-3">Appointments with a fee</h2>
    @endif

    @if ($appointments->isEmpty())
        <x-empty-state icon="credit-card" title="No payment records" text="Appointments with a fee will appear here once payments are enabled." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Appointment</th><th>Patient</th><th>Amount</th><th>Payment</th><th>Appointment status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($appointments as $a)
                        <tr>
                            <td><span class="font-mono text-xs">{{ $a->reference }}</span><span class="block text-xs text-ink-muted">{{ $a->startsAtLocal()->format('j M Y, g:i A') }}</span></td>
                            <td>{{ $a->patient->name }}</td>
                            <td>{{ $a->currency }} {{ number_format($a->fee_amount) }}</td>
                            <td><x-status-badge :status="$a->payment_status" /></td>
                            <td><x-status-badge :status="$a->status" /></td>
                            <td class="text-right"><a href="{{ route('admin.appointments.show', $a) }}" class="btn-secondary btn-sm">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$appointments" />
    @endif
@endsection
