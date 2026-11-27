@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $plan->exists ? 'Edit plan' : 'Add plan')

@section('content')
    <x-page-header :title="$plan->exists ? 'Edit '.$plan->name : 'Add a plan'" />

    <form method="POST" data-once class="card-pad max-w-xl space-y-5" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}">
        @csrf
        @if ($plan->exists) @method('PUT') @endif
        <x-field name="name" label="Plan name" :value="$plan->name" required />
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="price_monthly" type="number" min="0" label="Price per month (₹)" :value="$plan->price_monthly" required help="0 means free." />
            <x-field name="max_doctors" type="number" min="1" label="Doctor limit" :value="$plan->max_doctors" help="Leave empty for unlimited." />
        </div>
        <x-textarea name="features" label="Included features" :value="implode(\"\n\", $plan->features ?? [])" rows="4" help="One per line." />
        <x-select name="status" label="Status" required :options="['active' => 'Active', 'archived' => 'Archived']" :value="$plan->status" />
        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.plans.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save</button></div>
    </form>
@endsection
