@extends('layouts.app')
@section('title', 'Subscription invoices')

@section('content')
    <x-page-header title="Subscription invoices" :subtitle="'Outstanding: '.config('doctorapp.defaults.currency').' '.number_format($outstanding)" />

    <details class="card-pad mb-6 max-w-3xl" @if ($errors->any()) open @endif>
        <summary class="cursor-pointer font-semibold text-ink">Issue an invoice</summary>
        <form method="POST" action="{{ route('admin.invoices.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2" data-once>@csrf
            <x-select name="hospital_id" label="Hospital" required placeholder="Choose a hospital"
                :options="$hospitals->mapWithKeys(fn ($h) => [$h->id => $h->name.' · '.($h->plan ? $h->plan->name.($h->plan->price_monthly ? ' (₹'.number_format($h->plan->price_monthly).'/mo)' : ' (free)') : 'no plan')])->all()" />
            <x-field name="months" type="number" min="1" max="12" label="Months" :value="old('months', 1)" required />
            <x-field name="amount" type="number" min="1" label="Amount override (optional)" help="Leave empty to bill plan price × months." />
            <x-field name="notes" label="Note (optional)" />
            <div class="sm:col-span-2"><button class="btn-primary">Issue invoice</button></div>
        </form>
    </details>

    <x-filter-bar :reset="route('admin.invoices.index')" :active="collect($filters)->filter()->count()">
        <x-select name="status" label="Status" placeholder="Any" :options="['open' => 'Open', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Void']" :value="$filters['status'] ?? null" />
        <x-select name="hospital_id" label="Hospital" placeholder="All" :options="$hospitals->pluck('name', 'id')->all()" :value="$filters['hospital_id'] ?? null" />
    </x-filter-bar>

    @if ($invoices->isEmpty())
        <x-empty-state icon="credit-card" title="No invoices" text="Issue one above when a hospital's subscription is due." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Invoice</th><th>Hospital</th><th>Period</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($invoices as $i)
                        <tr>
                            <td><span class="block font-mono text-xs">{{ $i->number }}</span><span class="block text-xs text-ink-muted">{{ $i->plan_name }}</span></td>
                            <td class="font-medium text-ink">{{ $i->hospital?->name }}</td>
                            <td class="whitespace-nowrap">{{ $i->period_start->format('j M Y') }} – {{ $i->period_end->format('j M Y') }}</td>
                            <td>{{ $i->currency }} {{ number_format($i->amount) }}</td>
                            <td>
                                @php($tone = match (true) { $i->status === 'paid' => 'emerald', $i->status === 'void' => 'slate', $i->isOverdue() => 'rose', default => 'amber' })
                                <span class="badge bg-{{ $tone }}-50 text-{{ $tone }}-700 ring-{{ $tone }}-200">{{ $i->isOverdue() ? 'Overdue' : ucfirst($i->status) }}</span>
                                @if ($i->status === 'paid')<span class="block text-xs text-ink-muted">{{ \App\Models\SubscriptionInvoice::METHODS[$i->payment_method] ?? '' }}{{ $i->payment_reference ? ' · '.$i->payment_reference : '' }}</span>
                                @elseif ($i->isOpen())<span class="block text-xs text-ink-muted">Due {{ $i->due_date->format('j M Y') }}</span>@endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($i->isOpen())
                                    <details class="relative inline-block text-left">
                                        <summary class="btn-secondary btn-sm cursor-pointer">Mark paid</summary>
                                        <form method="POST" action="{{ route('admin.invoices.paid', $i) }}" class="card-pad absolute right-0 z-10 mt-2 w-72 space-y-3 shadow-lg" data-once>@csrf
                                            <x-select name="payment_method" label="Received by" required :options="\App\Models\SubscriptionInvoice::METHODS" />
                                            <x-field name="payment_reference" label="Reference (optional)" help="Bank reference or UPI transaction id" />
                                            <button class="btn-primary w-full">Confirm payment received</button>
                                        </form>
                                    </details>
                                    <x-confirm-form :action="route('admin.invoices.void', $i)" title="Void this invoice?" message="It can no longer be paid. Issue a new one if needed." confirm="Void" trigger="Void" trigger-class="btn-ghost btn-sm !text-rose-600" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$invoices" />
    @endif
@endsection
