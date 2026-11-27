@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $role->exists ? 'Edit role' : 'Add role')

@section('content')
    <x-page-header :title="$role->exists ? 'Edit '.$role->name : 'Add a role'" />

    <form method="POST" data-once class="max-w-3xl space-y-6" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}">
        @csrf
        @if ($role->exists) @method('PUT') @endif
        <section class="card-pad space-y-5">
            <x-field name="name" label="Role name" :value="$role->name" required />
            <x-field name="description" label="Description" :value="$role->description" />
        </section>
        <section class="card-pad">
            <h2 class="section-title">Module access</h2>
            <p class="mt-1 text-sm text-ink-muted">A module's menu item is shown to people whose role includes View. The server checks every action regardless.</p>
            @php($selected = old('permissions', $granted))
            <div class="mt-4 table-wrap">
                <table class="table">
                    <thead><tr><th>Module</th>@foreach (\App\Models\Permission::ACTIONS as $label)<th class="text-center">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach (\App\Models\Permission::MODULES as $module => $moduleLabel)
                            <tr>
                                <td class="font-medium text-ink">{{ $moduleLabel }}</td>
                                @foreach (\App\Models\Permission::ACTIONS as $action => $label)
                                    @php($key = $module.'.'.$action)
                                    <td class="text-center"><input type="checkbox" name="permissions[]" value="{{ $key }}" aria-label="{{ $moduleLabel }}: {{ $label }}" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(in_array($key, $selected, true))></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.roles.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save</button></div>
    </form>
@endsection
