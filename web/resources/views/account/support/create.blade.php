@extends('layouts.app')
@section('title', 'New support request')

@section('content')
    <x-page-header title="Contact support" subtitle="Tell us what is wrong. Our team can move an appointment, help you reschedule or cancel, and answer questions." />

    <form method="POST" action="{{ route($area.'.support.store') }}" class="card-pad max-w-2xl space-y-5" data-once>
        @csrf
        <x-select name="appointment_id" label="Which appointment is this about?" :value="$selected"
                  :options="$appointments->mapWithKeys(fn ($a) => [$a->id => $a->startsAtLocal()->format('D j M, g:i A').' · '.($area === 'doctor' ? $a->patient->name : ($a->doctor->doctorProfile?->displayName() ?? $a->doctor->name)).' · '.$a->reference.' ('.$a->status->label().')'])->all()"
                  placeholder="Not about a specific appointment" />
        <x-select name="category" label="What do you need help with?" required :value="$category" :options="$categories" placeholder="Choose…" />
        <x-textarea name="message" label="Your message" rows="6" maxlength="2000" required help="Say what you need, for example the date and time that would suit you." />
        <div class="flex justify-end gap-3">
            <a href="{{ route($area.'.support.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">Send to support</button>
        </div>
    </form>
@endsection
