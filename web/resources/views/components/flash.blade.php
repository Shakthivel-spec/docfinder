@php($messages = ['success' => 'alert-success', 'error' => 'alert-error', 'info' => 'alert-info', 'warning' => 'alert-warn'])
@foreach ($messages as $key => $class)
    @if (session($key))
        <div class="{{ $class }} mb-5" role="{{ $key === 'error' ? 'alert' : 'status' }}" x-data="{ open: true }" x-show="open" x-cloak>
            <x-icon :name="$key === 'success' ? 'check' : ($key === 'error' ? 'exclamation' : 'info')" class="h-5 w-5 shrink-0" />
            <p class="flex-1">{{ session($key) }}</p>
            <button type="button" class="opacity-60 hover:opacity-100" @click="open = false" aria-label="Dismiss"><x-icon name="x" class="h-4 w-4" /></button>
        </div>
    @endif
@endforeach
@if ($errors->any() && ! $errors->hasAny(['email', 'password']) && request()->isMethod('GET') === false)
    {{-- Field-level errors are shown by each field; this summary helps screen-reader and long-form users. --}}
    <div class="alert-error mb-5" role="alert">
        <x-icon name="exclamation" class="h-5 w-5 shrink-0" />
        <div>
            <p class="font-medium">Please fix the highlighted fields.</p>
        </div>
    </div>
@endif
