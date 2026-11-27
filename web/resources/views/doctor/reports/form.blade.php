@extends('layouts.app')
@section('title', ($note ? 'Edit' : 'Write').' notes · '.$a->patient->name)

@section('content')
    @php
        $v = fn ($f) => old($f, $note?->$f);
        $meds = old('prescribed_medicines', $note?->prescribed_medicines ?? []);
    @endphp
    <x-page-header :title="($note ? 'Edit' : 'Write').' notes · '.$a->patient->name" :subtitle="$a->startsAtLocal()->format('D, j M Y, g:i A').' ('.$timezone.')'" />

    @if ($blocked)<div class="alert-warn mb-4"><x-icon name="info" class="h-5 w-5 shrink-0" /><p>{{ $blocked }}</p></div>@endif

    <form method="POST" action="{{ $note ? route('doctor.notes.update', $note->id) : route('doctor.notes.store', $a->id) }}" class="max-w-3xl space-y-5" data-once
          x-data="{ meds: @js(array_values($meds ?: [])) }">
        @csrf
        @if ($note) @method('PATCH') @endif

        <section class="card-pad space-y-4">
            <x-textarea name="chief_complaints" label="Chief complaints" :value="$v('chief_complaints')" rows="3" maxlength="5000" help="Required to finalise." />
            <x-textarea name="symptoms" label="Symptoms" :value="$v('symptoms')" rows="3" maxlength="5000" />
            <x-textarea name="diagnosis" label="Diagnosis" :value="$v('diagnosis')" rows="3" maxlength="5000" help="Required to finalise." />
            <x-textarea name="clinical_observations" label="Clinical observations" :value="$v('clinical_observations')" rows="3" maxlength="5000" />
            <x-textarea name="treatment_plan" label="Treatment plan" :value="$v('treatment_plan')" rows="3" maxlength="5000" />
        </section>

        <section class="card-pad space-y-3">
            <div class="flex items-center justify-between"><h2 class="section-title">Prescribed medicines</h2><button type="button" class="btn-secondary btn-sm" @click="meds.push({name:'',dosage:'',frequency:'',duration:'',instructions:''})" :disabled="meds.length >= 30">Add medicine</button></div>
            <template x-for="(m, i) in meds" :key="i">
                <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-4">
                    <input :name="`prescribed_medicines[${i}][name]`" x-model="m.name" class="input sm:col-span-2" placeholder="Medicine name" maxlength="150" required>
                    <input :name="`prescribed_medicines[${i}][dosage]`" x-model="m.dosage" class="input" placeholder="Dosage" maxlength="100">
                    <input :name="`prescribed_medicines[${i}][frequency]`" x-model="m.frequency" class="input" placeholder="Frequency" maxlength="100">
                    <input :name="`prescribed_medicines[${i}][duration]`" x-model="m.duration" class="input" placeholder="Duration" maxlength="100">
                    <input :name="`prescribed_medicines[${i}][instructions]`" x-model="m.instructions" class="input sm:col-span-2" placeholder="Instructions" maxlength="255">
                    <button type="button" class="btn-ghost btn-sm !text-rose-600" @click="meds.splice(i, 1)">Remove</button>
                </div>
            </template>
            <p class="text-sm text-ink-muted" x-show="!meds.length">No medicines added.</p>
            @error('prescribed_medicines.*.name')<p class="field-error">{{ $message }}</p>@enderror
        </section>

        <section class="card-pad space-y-4">
            <x-textarea name="follow_up_instructions" label="Follow-up instructions" :value="$v('follow_up_instructions')" rows="2" maxlength="5000" />
            <x-field name="follow_up_date" type="date" label="Follow-up date" :value="$v('follow_up_date') ? \Illuminate\Support\Carbon::parse($v('follow_up_date'))->format('Y-m-d') : ''" />
            <x-textarea name="additional_notes" label="Additional notes" :value="$v('additional_notes')" rows="3" maxlength="5000" />
        </section>

        <div class="flex flex-wrap justify-end gap-3">
            <a href="{{ route('doctor.appointments.show', $a->id) }}" class="btn-secondary">Cancel</a>
            <button name="status" value="draft" class="btn-secondary">Save as draft (private)</button>
            <button name="status" value="final" class="btn-primary">Finalise and share with the patient</button>
        </div>
    </form>
@endsection
