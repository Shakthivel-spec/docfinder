@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $patient ? 'Edit patient' : 'Add patient')

@section('content')
    @php($editing = (bool) $patient)
    @php($profile = $patient?->customerProfile)
    <x-page-header :title="$editing ? 'Edit '.$patient->name : 'Add a patient'" />

    <form method="POST" data-once class="max-w-2xl space-y-6"
          action="{{ $editing ? route('admin.patients.update', $patient) : route('admin.patients.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card-pad space-y-5">
            <h2 class="section-title">Account</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="name" label="Full name" :value="$patient?->name" required class="sm:col-span-2" />
                <x-field name="email" type="email" label="Email" :value="$patient?->email" required help="The invitation and appointment emails go here." />
                <x-field name="phone" type="tel" label="Phone" :value="$patient?->phone" />
                <x-field name="date_of_birth" type="date" label="Date of birth" :value="$profile?->date_of_birth?->format('Y-m-d')" max="{{ now()->subDay()->format('Y-m-d') }}" />
                <x-select name="gender" label="Gender" :options="['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say']" :value="$profile?->gender" placeholder="Not stated" />
            </div>
        </section>

        <div class="flex justify-end gap-3">
            <a data-modal-close href="{{ $editing ? route('admin.patients.show', $patient) : route('admin.patients.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">{{ $editing ? 'Save changes' : 'Add patient & send invitation' }}</button>
        </div>
    </form>
@endsection
