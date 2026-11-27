@extends('layouts.app')
@section('title', 'Invoice '.$invoice->number)

@section('content')
    <x-page-header :title="'Invoice '.$invoice->number">
        <button type="button" class="btn-secondary btn-sm" onclick="window.print()"><x-icon name="download" class="h-4 w-4" /> Print / save as PDF</button>
        <a href="{{ route('admin.billing.index') }}" class="btn-ghost btn-sm">Back</a>
    </x-page-header>

    <article class="card-pad max-w-2xl space-y-5 text-sm">
        <header class="flex items-start justify-between gap-4">
            <div><p class="text-lg font-semibold text-ink">{{ config('app.name') }}</p><p class="text-ink-muted">Subscription invoice</p></div>
            <div class="text-right"><p class="font-mono">{{ $invoice->number }}</p><p class="text-ink-muted">Status: <strong>{{ $invoice->isOverdue() ? 'Overdue' : ucfirst($invoice->status) }}</strong></p></div>
        </header>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Billed to</p><p class="font-medium text-ink">{{ $invoice->hospital->name }}</p><p class="text-ink-soft">{{ collect([$invoice->hospital->address, $invoice->hospital->city])->filter()->implode(', ') }}</p></div>
            <div><p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Due date</p><p>{{ $invoice->due_date->format('j M Y') }}</p></div>
        </div>
        <table class="table">
            <thead><tr><th>Description</th><th class="text-right">Amount</th></tr></thead>
            <tbody>
                <tr><td>{{ $invoice->plan_name }} plan<br><span class="text-xs text-ink-muted">{{ $invoice->period_start->format('j M Y') }} – {{ $invoice->period_end->format('j M Y') }}</span>@if ($invoice->notes)<br><span class="text-xs text-ink-muted">{{ $invoice->notes }}</span>@endif</td><td class="text-right">{{ $invoice->currency }} {{ number_format($invoice->amount) }}</td></tr>
                <tr class="font-semibold"><td>Total</td><td class="text-right">{{ $invoice->currency }} {{ number_format($invoice->amount) }}</td></tr>
            </tbody>
        </table>
        @if ($invoice->status === 'paid')
            <p class="text-emerald-700">Paid on {{ $invoice->paid_at->format('j M Y') }}{{ $invoice->payment_method ? ' by '.(\App\Models\SubscriptionInvoice::METHODS[$invoice->payment_method] ?? $invoice->payment_method) : '' }}{{ $invoice->payment_reference ? ' (ref. '.$invoice->payment_reference.')' : '' }}.</p>
        @elseif ($invoice->isOpen())
            <p class="text-ink-soft">Please pay by bank transfer or UPI and share the reference with the platform administrator.</p>
        @endif
    </article>
@endsection
