@extends('layouts.app')
@section('title', 'Roles & permissions')

@section('content')
    <x-page-header title="Roles & permissions">
        <a data-modal href="{{ route('admin.roles.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add role</a>
    </x-page-header>

    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Role</th><th>Permissions</th><th>Admins</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($roles as $r)
                    <tr>
                        <td><span class="block font-medium text-ink">{{ $r->name }}@if ($r->is_system) <span class="badge bg-violet-50 text-violet-700 ring-violet-200">Built-in</span>@endif</span><span class="block text-xs text-ink-muted">{{ $r->description }}</span></td>
                        <td>{{ $r->permissions_count }} of {{ count(\App\Models\Permission::CATALOG) }}</td>
                        <td>{{ $r->users_count }}</td>
                        <td class="text-right">
                            <a data-modal href="{{ route('admin.roles.edit', $r) }}" class="btn-ghost btn-sm">Edit</a>
                            @unless ($r->is_system)
                                <x-confirm-form :action="route('admin.roles.destroy', $r)" method="DELETE" :title="'Delete '.$r->name.'?'" message="Admins must be moved to another role first." confirm="Delete" trigger="Delete" trigger-class="btn-ghost btn-sm !text-rose-600" />
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
