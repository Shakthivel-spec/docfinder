@extends('layouts.app')
@section('title', 'Admin users')

@section('content')
    <x-page-header title="Admin users">
        <a data-modal href="{{ route('admin.admins.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add admin</a>
    </x-page-header>

    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Admin</th><th>Access</th><th>Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($admins as $admin)
                    <tr>
                        <td><span class="flex items-center gap-3"><x-avatar :name="$admin->name" size="h-9 w-9 text-xs" /><span><span class="block font-medium text-ink">{{ $admin->name }}{{ $admin->id === auth()->id() ? ' (you)' : '' }}</span><span class="block text-xs text-ink-muted">{{ $admin->email }}</span></span></span></td>
                        <td class="whitespace-normal">
                            @if ($admin->is_super_admin)<span class="badge bg-violet-50 text-violet-700 ring-violet-200">Super admin</span>
                            @else<span class="text-xs text-ink-soft">{{ $admin->permissions->count() }} of {{ count(\App\Models\Permission::CATALOG) }} permissions</span>@endif
                        </td>
                        <td><span class="badge {{ $admin->isActive() ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-rose-50 text-rose-700 ring-rose-200' }}">{{ $admin->status->label() }}</span></td>
                        <td class="text-right">
                            @if (! $admin->is_super_admin || auth()->user()->is_super_admin)
                                <a data-modal href="{{ route('admin.admins.edit', $admin) }}" class="btn-ghost btn-sm">Edit</a>
                            @endif
                            @if ($admin->id !== auth()->id() && (! $admin->is_super_admin || auth()->user()->is_super_admin))
                                <form method="POST" action="{{ route('admin.admins.toggle', $admin) }}" class="inline">@csrf<button class="btn-ghost btn-sm {{ $admin->isActive() ? '!text-rose-600' : '' }}">{{ $admin->isActive() ? 'Deactivate' : 'Activate' }}</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
