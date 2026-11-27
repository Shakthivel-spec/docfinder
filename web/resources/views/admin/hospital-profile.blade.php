@extends('layouts.app')
@section('title', 'Hospital profile')

@section('content')
    <x-page-header title="Hospital profile" />

    <form method="POST" action="{{ route('admin.hospital.update') }}" data-once class="card-pad max-w-2xl space-y-5">
        @csrf
        @method('PUT')
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="name" label="Hospital name" :value="$hospital->name" required class="sm:col-span-2" />
            <x-field name="email" type="email" label="Contact email" :value="$hospital->email" />
            <x-field name="phone" type="tel" label="Phone" :value="$hospital->phone" />
            <x-field name="city" label="City" :value="$hospital->city" />
            <x-field name="address" label="Address" :value="$hospital->address" />
            <x-field name="default_fee" type="number" min="0" label="Default consultation fee (₹)" :value="$hospital->settings['default_fee'] ?? null" class="sm:col-span-2" help="Suggested when you add a doctor. Each doctor's own fee is set on their profile." />
        </div>
        <div class="alert-info"><x-icon name="info" class="h-5 w-5 shrink-0" /><p>Plan: <strong>{{ $hospital->plan?->name ?? 'No plan' }}</strong> ({{ ucfirst($hospital->subscription_status) }}). Plan and subscription are managed by the platform administrator.</p></div>
        <div class="flex justify-end"><button class="btn-primary">Save</button></div>
    </form>
@endsection
