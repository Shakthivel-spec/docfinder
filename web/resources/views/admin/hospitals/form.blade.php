@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $hospital->exists ? 'Edit hospital' : 'Add hospital')

@section('content')
    <x-page-header :title="$hospital->exists ? 'Edit '.$hospital->name : 'Add a hospital'" />

    <form method="POST" data-once class="max-w-2xl space-y-6"
          action="{{ $hospital->exists ? route('admin.hospitals.update', $hospital) : route('admin.hospitals.store') }}">
        @csrf
        @if ($hospital->exists) @method('PUT') @endif

        <section class="card-pad space-y-5">
            <h2 class="section-title">Hospital</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="name" label="Name" :value="$hospital->name" required class="sm:col-span-2" />
                <x-field name="email" type="email" label="Contact email" :value="$hospital->email" />
                <x-field name="phone" type="tel" label="Phone" :value="$hospital->phone" />
                <x-field name="city" label="City" :value="$hospital->city" />
                <x-field name="address" label="Address" :value="$hospital->address" />
            </div>
        </section>

        <section class="card-pad space-y-5">
            <h2 class="section-title">Subscription</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-select name="subscription_plan_id" label="Plan" :options="$plans->pluck('name', 'id')->all()" :value="$hospital->subscription_plan_id" placeholder="No plan" />
                <x-select name="subscription_status" label="Subscription status" required :options="['trial' => 'Trial', 'active' => 'Active', 'expired' => 'Expired (no new bookings)', 'cancelled' => 'Cancelled (no new bookings)']" :value="$hospital->subscription_status" />
                <x-field name="subscription_ends_at" type="date" label="Ends on" :value="$hospital->subscription_ends_at?->format('Y-m-d')" />
                <x-select name="status" label="Hospital status" required :options="['active' => 'Active', 'inactive' => 'Inactive (hidden from patients)']" :value="$hospital->status" />
            </div>
        </section>

        @unless ($hospital->exists)
            <section class="card-pad space-y-5">
                <h2 class="section-title">Hospital administrator</h2>
                <p class="text-sm text-ink-muted">This person manages the hospital's doctors, schedules and appointments, and sees only this hospital's data.</p>
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-field name="admin_name" label="Full name" required />
                    <x-field name="admin_email" type="email" label="Email" required />
                    <x-field name="admin_password" type="password" label="Temporary password" required autocomplete="new-password" class="sm:col-span-2" help="At least 10 characters with letters and numbers. They must change it at first sign in." />
                </div>
            </section>
        @endunless

        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.hospitals.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save</button></div>
    </form>
@endsection
