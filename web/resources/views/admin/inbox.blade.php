@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
    <x-page-header title="Notifications">
        @if ($items->total() > 0)
            @if ($unread > 0)
                <form method="POST" action="{{ route($area.'.inbox.read-all') }}" class="inline">@csrf<button class="btn-secondary btn-sm"><x-icon name="check" class="h-4 w-4" /> Read all</button></form>
            @endif
            <x-confirm-form :action="route($area.'.inbox.clear')" method="DELETE" title="Clear all notifications?"
                message="This removes every notification from your list. Appointments, payments and the activity log are not affected."
                confirm="Clear all" trigger="Clear all" trigger-class="btn-secondary btn-sm !text-rose-600" />
        @endif
    </x-page-header>

    @if ($items->isEmpty())
        <x-empty-state icon="bell" title="You're all caught up" text="New appointments, payments and doctor updates for your hospital appear here." />
    @else
        <ul class="card divide-y divide-slate-100">
            @foreach ($items as $n)
                @php($d = $n->data)
                <li class="flex items-start gap-3 px-4 py-3">
                    <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $n->read_at ? 'bg-transparent' : 'bg-brand-600' }}" @if (! $n->read_at) title="Unread" @endif></span>
                    <a href="{{ route($area.'.inbox.open', $n->id) }}" class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-ink">{{ $d['title'] ?? 'Notification' }}</span>
                        <span class="block text-sm text-ink-soft">{{ $d['body'] ?? '' }}</span>
                        <span class="mt-0.5 block text-xs text-ink-muted">{{ $n->created_at->setTimezone($timezone)->format('j M Y, g:i A') }}</span>
                    </a>
                    <form method="POST" action="{{ route($area.'.inbox.destroy', $n->id) }}">@csrf @method('DELETE')<button class="btn-ghost btn-sm" aria-label="Remove this notification"><x-icon name="x" class="h-4 w-4" /></button></form>
                </li>
            @endforeach
        </ul>
        <x-pagination :paginator="$items" />
    @endif
@endsection
