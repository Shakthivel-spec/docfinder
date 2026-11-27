@props(['status'])
{{-- Badge for a support request's status (a plain string, not an enum). --}}
@php
    $c = ['open' => 'sky', 'in_progress' => 'violet', 'waiting_for_user' => 'amber', 'resolved' => 'emerald', 'closed' => 'slate'][$status] ?? 'slate';
    $label = \App\Models\SupportRequest::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', $status));
@endphp
<span {{ $attributes->merge(['class' => "badge bg-{$c}-50 text-{$c}-700 ring-{$c}-200"]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-{{ $c }}-600"></span>{{ $label }}
</span>
