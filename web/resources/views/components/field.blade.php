@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'required' => false, 'icon' => null])
{{-- Labelled input with validation message. Extra attributes (placeholder, autocomplete, min...) go to the input.
     `icon` adds a leading Lucide icon; password fields get a show/hide toggle. --}}
@php
    $id = 'f-'.str_replace(['.', '[', ']'], '-', $name);
    $isPassword = $type === 'password';
    $pad = trim(($icon ? '!pl-10 ' : '').($isPassword ? '!pr-11' : ''));
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($required)<span class="text-rose-500" aria-hidden="true"> *</span>@endif</label>
    @endif
    <div class="relative" @if ($isPassword) x-data="{ show: false }" @endif>
        @if ($icon)<x-icon :name="$icon" class="pointer-events-none absolute left-3.5 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-slate-400" />@endif
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
               @if ($isPassword) :type="show ? 'text' : 'password'" @else value="{{ old($name, $value) }}" @endif
               @required($required)
               aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
               @if ($errors->has($name)) aria-describedby="{{ $id }}-error" @endif
               {{ $attributes->except('class')->merge(['class' => trim('input '.$pad.($errors->has($name) ? ' input-error' : ''))]) }}>
        @if ($isPassword)
            <button type="button" @click="show = !show" :aria-pressed="show" :aria-label="show ? 'Hide password' : 'Show password'"
                    class="absolute right-1.5 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 transition hover:bg-brand-50 hover:text-brand-700">
                <span x-show="!show"><x-icon name="eye" class="h-[18px] w-[18px]" /></span>
                <span x-show="show" x-cloak><x-icon name="eye-off" class="h-[18px] w-[18px]" /></span>
            </button>
        @endif
    </div>
    @if ($help && ! $errors->has($name))<p class="help">{{ $help }}</p>@endif
    @error($name)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@enderror
</div>
