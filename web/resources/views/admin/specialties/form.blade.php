@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $specialty->exists ? 'Edit specialty' : 'Add specialty')

@section('content')
    <x-page-header :title="$specialty->exists ? 'Edit '.$specialty->name : 'Add a specialty'" />

    <form method="POST" data-once class="card-pad max-w-xl space-y-5"
          action="{{ $specialty->exists ? route('admin.specialties.update', $specialty) : route('admin.specialties.store') }}">
        @csrf
        @if ($specialty->exists) @method('PUT') @endif
        <x-field name="name" label="Name" :value="$specialty->name" required />
        <x-textarea name="description" label="Description" :value="$specialty->description" rows="3" maxlength="500" />
        <x-field name="icon" label="Icon" :value="$specialty->icon" help="Optional icon key, e.g. stethoscope or brain." />
        <x-select name="status" label="Status" required :options="['active' => 'Active', 'archived' => 'Archived (hidden from patients)']" :value="$specialty->status" />
        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.specialties.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save</button></div>
    </form>
@endsection
