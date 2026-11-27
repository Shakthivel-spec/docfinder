@extends('layouts.app')
@section('title', 'Support')

@section('content')
    <x-page-header title="Support" subtitle="Ask our team about an appointment: a time change, rescheduling, cancelling or a problem.">
        <a href="{{ route($area.'.support.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New request</a>
    </x-page-header>

    @if ($requests->isEmpty())
        <x-empty-state icon="message-square" title="No support requests yet" text="Open an appointment and choose Contact support, or start a request here." />
    @else
        <ul class="card divide-y divide-slate-100" data-support-list>
            @foreach ($requests as $r)
                @php($unread = $r->unreadForRequester() > 0)
                <li>
                    <a href="{{ route($area.'.support.show', $r->id) }}" class="flex flex-wrap items-center gap-3 px-4 py-3 hover:bg-paper">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $unread ? 'bg-brand-600' : 'bg-transparent' }}" @if ($unread) title="New reply" @endif></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm {{ $unread ? 'font-semibold' : 'font-medium' }} text-ink">{{ $r->subject }}</span>
                            <span class="block text-xs text-ink-muted">{{ $r->reference }} · {{ $r->last_message_at?->setTimezone($timezone)->format('j M Y, g:i A') }}</span>
                        </span>
                        <x-support-status :status="$r->status" />
                    </a>
                </li>
            @endforeach
        </ul>
        <x-pagination :paginator="$requests" />
    @endif
@endsection
