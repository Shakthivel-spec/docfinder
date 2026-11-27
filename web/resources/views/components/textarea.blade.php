@props(['name', 'label' => null, 'value' => null, 'help' => null, 'rows' => 4, 'required' => false])
@php($id = 'f-'.str_replace(['.', '[', ']'], '-', $name))
<div {{ $attributes->only('class') }}>
    @if ($label)<label for="{{ $id }}" class="label">{{ $label }}@if ($required)<span class="text-rose-500" aria-hidden="true"> *</span>@endif</label>@endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required)
              aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
              {{ $attributes->except('class')->merge(['class' => 'input'.($errors->has($name) ? ' input-error' : '')]) }}>{{ old($name, $value) }}</textarea>
    @if ($help && ! $errors->has($name))<p class="help">{{ $help }}</p>@endif
    @error($name)<p class="field-error">{{ $message }}</p>@enderror
</div>
