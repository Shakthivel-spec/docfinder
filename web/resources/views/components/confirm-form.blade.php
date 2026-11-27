@props(['action', 'method' => 'POST', 'title', 'message', 'confirm' => 'Confirm', 'danger' => true, 'reason' => null, 'reasonRequired' => false, 'trigger' => 'Open', 'triggerClass' => 'btn-secondary btn-sm'])
{{-- Confirmation dialog for destructive actions. Optional free-text reason. --}}
<div x-data="{ open: false }" class="inline-block">
    <button type="button" class="{{ $triggerClass }}" @click="open = true">{{ $trigger }}</button>

    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true"
         @keydown.escape.window="open = false">
        <div class="fixed inset-0 bg-slate-900/50" @click="open = false"></div>
        <form method="POST" action="{{ $action }}" data-once class="card relative w-full max-w-md p-6 text-left"
              x-show="open" x-transition>
            @csrf
            @if (! in_array(strtoupper($method), ['GET', 'POST']))@method($method)@endif
            <h2 class="text-lg font-semibold">{{ $title }}</h2>
            <p class="mt-2 text-sm text-ink-soft">{{ $message }}</p>
            @if ($reason)
                <div class="mt-4">
                    <label class="label">{{ $reason }}@if ($reasonRequired)<span class="text-rose-500"> *</span>@endif</label>
                    <textarea name="reason" rows="3" maxlength="255" class="input" @required($reasonRequired)></textarea>
                </div>
            @endif
            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" class="btn-secondary" @click="open = false">Go back</button>
                <button type="submit" class="{{ $danger ? 'btn-danger' : 'btn-primary' }}">{{ $confirm }}</button>
            </div>
        </form>
    </div>
</div>
