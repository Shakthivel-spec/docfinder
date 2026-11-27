@props(['status'])
{{-- One badge for every enum with label()/badge(): colour meaning stays identical across web and mobile. --}}
@php($c = $status->badge())
<span {{ $attributes->merge(['class' => "badge bg-{$c}-50 text-{$c}-700 ring-{$c}-200"]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-{{ $c }}-600"></span>{{ $status->label() }}
</span>
