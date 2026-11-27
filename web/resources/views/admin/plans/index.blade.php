@extends('layouts.app')
@section('title', 'Subscription plans')

@section('content')
    <x-page-header title="Subscription plans">
        <a data-modal href="{{ route('admin.plans.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add plan</a>
    </x-page-header>

    @if ($plans->isEmpty())
        <x-empty-state icon="tag" title="No plans yet" text="Plans decide how many doctors a hospital can have."><a data-modal href="{{ route('admin.plans.create') }}" class="btn-primary">Add plan</a></x-empty-state>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Plan</th><th>Price / month</th><th>Doctor limit</th><th>Hospitals</th><th>Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($plans as $p)
                        <tr>
                            <td><span class="block font-medium text-ink">{{ $p->name }}</span><span class="block text-xs text-ink-muted">{{ collect($p->features)->take(3)->implode(' · ') }}</span></td>
                            <td>{{ $p->price_monthly ? '₹'.number_format($p->price_monthly) : 'Free' }}</td>
                            <td>{{ $p->max_doctors ?? 'Unlimited' }}</td>
                            <td>{{ $p->hospitals_count }}</td>
                            <td><span class="badge {{ $p->status === 'active' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ ucfirst($p->status) }}</span></td>
                            <td class="text-right"><a data-modal href="{{ route('admin.plans.edit', $p) }}" class="btn-ghost btn-sm">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
