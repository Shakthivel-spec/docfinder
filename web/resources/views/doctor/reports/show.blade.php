@extends('layouts.app')
@section('title', 'Notes · '.$note->patient->name)

@section('content')
    <x-page-header :title="'Notes · '.$note->patient->name" :subtitle="$note->consultation_date->setTimezone($timezone)->format('D, j M Y, g:i A')">
        <span class="badge {{ $note->status === 'final' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200' }}">{{ $note->status === 'final' ? 'Final: shared with the patient' : 'Draft: private' }}</span>
        <a href="{{ route('doctor.notes.edit', $note->appointment_id) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
        <a href="{{ route('doctor.reports.pdf', $note->id) }}" class="btn-primary btn-sm"><x-icon name="download" class="h-4 w-4" /> Download PDF</a>
    </x-page-header>

    <div class="card-pad max-w-3xl space-y-5 text-sm">
        @foreach (['chief_complaints' => 'Chief complaints', 'symptoms' => 'Symptoms', 'diagnosis' => 'Diagnosis', 'clinical_observations' => 'Clinical observations', 'treatment_plan' => 'Treatment plan', 'follow_up_instructions' => 'Follow-up instructions', 'additional_notes' => 'Additional notes'] as $field => $label)
            @if (filled($note->$field))<div><h2 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ $label }}</h2><p class="mt-1 whitespace-pre-line text-ink">{{ $note->$field }}</p></div>@endif
        @endforeach
        @if ($note->follow_up_date)<div><h2 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Follow-up date</h2><p class="mt-1">{{ $note->follow_up_date->format('j M Y') }}</p></div>@endif
        @if (! empty($note->prescribed_medicines))
            <div><h2 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Prescribed medicines</h2>
                <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($note->prescribed_medicines as $m)<li><strong>{{ $m['name'] }}</strong> {{ collect([$m['dosage'] ?? null, $m['frequency'] ?? null, $m['duration'] ?? null])->filter()->implode(' · ') }} @if (! empty($m['instructions']))<span class="text-ink-soft">({{ $m['instructions'] }})</span>@endif</li>@endforeach</ul></div>
        @endif
    </div>
@endsection
