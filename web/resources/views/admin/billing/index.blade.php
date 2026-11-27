@extends('layouts.app')
@section('title', 'Billing')

@section('content')
    <x-page-header title="Billing" />

    @php($status = $hospital->subscription_status)
    <section class="card-pad mb-6 max-w-xl">
        <h2 class="section-title">Your subscription</h2>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
            <div><dt class="text-ink-muted">Plan</dt><dd class="font-medium text-ink">{{ $hospital->plan?->name ?? 'No plan' }}</dd></div>
            <div><dt class="text-ink-muted">Status</dt><dd><span class="badge {{ in_array($status, ['active', 'trial'], true) ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-rose-50 text-rose-700 ring-rose-200' }}">{{ ucfirst($status) }}</span></dd></div>
            <div><dt class="text-ink-muted">Price</dt><dd>{{ $hospital->plan?->price_monthly ? '₹'.number_format($hospital->plan->price_monthly).' / month' : 'Free' }}</dd></div>
            <div><dt class="text-ink-muted">{{ $hospital->subscription_ends_at?->isPast() ? 'Ended' : 'Renews / ends' }}</dt><dd>{{ $hospital->subscription_ends_at?->format('j M Y') ?? 'No end date' }}</dd></div>
        </dl>
        @if (in_array($status, ['expired', 'cancelled'], true))
            <div class="alert-warn mt-4"><x-icon name="info" class="h-5 w-5 shrink-0" /><p>New bookings are paused. Existing appointments are not affected. Please contact the platform administrator to renew.</p></div>
        @endif
        <p class="mt-4 text-xs text-ink-muted">Invoices are issued by the platform administrator. Pay by bank transfer or UPI and share the reference with them.</p>
    </section>

    @if ($invoices->isEmpty())
        <x-empty-state icon="credit-card" title="No invoices yet" text="Your invoices will appear here." />
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Invoice</th><th>Period</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($invoices as $i)
                        <tr>
                            <td class="font-mono text-xs">{{ $i->number }}</td>
                            <td class="whitespace-nowrap">{{ $i->period_start->format('j M Y') }} – {{ $i->period_end->format('j M Y') }}</td>
                            <td>{{ $i->currency }} {{ number_format($i->amount) }}</td>
                            <td>
                                @php($tone = match (true) { $i->status === 'paid' => 'emerald', $i->status === 'void' => 'slate', $i->isOverdue() => 'rose', default => 'amber' })
                                <span class="badge bg-{{ $tone }}-50 text-{{ $tone }}-700 ring-{{ $tone }}-200">{{ $i->isOverdue() ? 'Overdue' : ucfirst($i->status) }}</span>
                                @if ($i->isOpen())<span class="block text-xs text-ink-muted">Due {{ $i->due_date->format('j M Y') }}</span>@endif
                            </td>
                            <td class="text-right"><a href="{{ route('admin.billing.show', $i->id) }}" class="btn-secondary btn-sm">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pagination :paginator="$invoices" />
    @endif
@endsection
