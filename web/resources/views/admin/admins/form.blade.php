@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $admin ? 'Edit admin' : 'Add admin')

@section('content')
    <x-page-header :title="$admin ? 'Edit '.$admin->name : 'Add an administrator'" />

    <form method="POST" data-once class="max-w-3xl space-y-6" action="{{ $admin ? route('admin.admins.update', $admin) : route('admin.admins.store') }}">
        @csrf
        @if ($admin) @method('PUT') @endif

        <section class="card-pad space-y-5">
            <x-field name="name" label="Full name" :value="$admin?->name" required />
            <x-field name="email" type="email" label="Email" :value="$admin?->email" required />
            <x-field name="password" type="password" label="{{ $admin ? 'New password (leave blank to keep)' : 'Temporary password' }}" :required="! $admin" autocomplete="new-password"
                     help="At least 10 characters with letters and numbers. They must change it at next sign in." />

            @if (auth()->user()->isSuperAdmin() && ! $admin?->is_super_admin)
                <x-select name="hospital_id" label="Hospital" required :options="$hospitals->pluck('name', 'id')->all()" :value="$admin?->hospital_id" placeholder="Choose a hospital" />
            @endif

            @if (! $admin?->is_super_admin && $roles->isNotEmpty())
                <x-select name="admin_role_id" label="Role (optional)" :options="$roles->pluck('name', 'id')->all()" :value="$admin?->admin_role_id" placeholder="No role" help="A role grants its permissions in addition to the ones ticked below." />
            @endif
        </section>

        @if (! $admin?->is_super_admin)
            <section class="card-pad">
                <h2 class="section-title">Permissions</h2>
                <p class="mt-1 text-sm text-ink-muted">What this person can do in each part of the console. The server enforces these; hidden menu items are only a convenience.</p>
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
                                        <td class="text-center">
                                            @if (isset($catalog[$key]))
                                                <input type="checkbox" name="permissions[]" value="{{ $key }}" aria-label="{{ $moduleLabel }}: {{ $label }}" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(in_array($key, $selected, true))>
                                            @else
                                                <span class="text-ink-muted" title="You can only grant permissions you hold yourself">–</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <div class="alert-info"><x-icon name="info" class="h-5 w-5 shrink-0" /><p>Super admins have every permission and are not restricted.</p></div>
        @endif

        <div class="flex justify-end gap-3"><a data-modal-close href="{{ route('admin.admins.index') }}" class="btn-secondary">Cancel</a><button class="btn-primary">Save</button></div>
    </form>
@endsection
