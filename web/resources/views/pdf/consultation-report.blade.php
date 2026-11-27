<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Consultation Report {{ $note->appointment->reference }}</title>
<style>
    @page { margin: 28px 34px 56px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1e293b; line-height: 1.5; }
    .band { background: #1d4ed8; color: #fff; padding: 16px 20px; border-radius: 6px; }
    .band h1 { margin: 0; font-size: 18px; letter-spacing: .3px; }
    .band .sub { font-size: 9px; color: #bfdbfe; margin-top: 3px; }
    .band .ref { text-align: right; font-size: 9px; color: #dbeafe; }
    .accent { height: 4px; background: #14b8a6; margin-bottom: 14px; border-radius: 0 0 4px 4px; }
    table { width: 100%; border-collapse: collapse; }
    .people td { width: 50%; vertical-align: top; padding: 0 6px 0 0; }
    .card { border: 1px solid #dbe4ee; border-radius: 6px; padding: 9px 12px; background: #f8fafc; }
    .label { font-size: 8px; text-transform: uppercase; letter-spacing: .8px; color: #64748b; }
    .name { font-size: 12px; font-weight: bold; color: #0f172a; margin: 1px 0 3px; }
    .muted { color: #64748b; }
    .section { margin-top: 12px; }
    .section h2 { page-break-after: avoid; margin: 0 0 4px; padding: 0 0 3px; font-size: 11px; color: #1d4ed8; border-bottom: 1.5px solid #14b8a6; }
    .body { white-space: pre-line; }
    .meds th { background: #eff6ff; color: #1e3a8a; text-align: left; font-size: 8.5px; padding: 5px 6px; border: 1px solid #dbe4ee; }
    .meds td { padding: 5px 6px; border: 1px solid #dbe4ee; vertical-align: top; }
    .meds tr { page-break-inside: avoid; }
    .pill { display: inline-block; background: #ccfbf1; color: #0f766e; padding: 1px 7px; border-radius: 8px; font-size: 8px; }
    .pill.draft { background: #fef3c7; color: #92400e; }
    .footer { position: fixed; left: 0; right: 0; bottom: -34px; font-size: 8px; color: #64748b; border-top: 1px solid #dbe4ee; padding-top: 5px; }
</style>
</head>
<body>
<div class="footer">
    Generated on {{ $generatedAt->format('d M Y, H:i') }} ({{ $timezone }}) · {{ $appName }} · Confidential medical record – for the patient and treating doctor only.
</div>

<div class="band">
    <table><tr>
        <td><h1>Consultation Report</h1><div class="sub">{{ $appName }} · Video consultation</div></td>
        <td class="ref">Consultation ID<br><strong style="font-size:12px;color:#fff">{{ $note->appointment->reference }}</strong></td>
    </tr></table>
</div>
<div class="accent"></div>

<table class="people"><tr>
    <td>
        <div class="card">
            <div class="label">Doctor</div>
            <div class="name">{{ $doctorProfile?->displayName() ?? $note->doctor->name }}</div>
            @if($doctorProfile?->specialty)<div>{{ $doctorProfile->specialty->name }}</div>@endif
            @if($doctorProfile?->qualifications)<div class="muted">{{ $doctorProfile->qualifications }}</div>@endif
            @if($doctorProfile?->license_number)<div class="muted">Reg. no. {{ $doctorProfile->license_number }}</div>@endif
        </div>
    </td>
    <td>
        <div class="card">
            <div class="label">Patient</div>
            <div class="name">{{ $note->patient->name }}</div>
            @php $age = $patientProfile?->date_of_birth?->age; @endphp
            @if($age !== null || $patientProfile?->gender)
                <div>{{ $age !== null ? $age.' years' : '' }}{{ $age !== null && $patientProfile?->gender ? ' · ' : '' }}{{ $patientProfile?->gender ? ucfirst($patientProfile->gender) : '' }}</div>
            @endif
            <div class="muted">Consulted {{ $date->format('d M Y, h:i A') }} · {{ $note->appointment->duration_minutes }} min</div>
            <div style="margin-top:3px"><span class="pill {{ $note->isFinal() ? '' : 'draft' }}">{{ $note->isFinal() ? 'Final' : 'Draft' }}</span></div>
        </div>
    </td>
</tr></table>

@php
    $sections = [
        'Chief complaints' => $note->chief_complaints,
        'Symptoms' => $note->symptoms,
        'Diagnosis' => $note->diagnosis,
        'Clinical observations' => $note->clinical_observations,
        'Treatment plan' => $note->treatment_plan,
    ];
@endphp

@foreach($sections as $title => $text)
    @if(filled($text))
        <div class="section"><h2>{{ $title }}</h2><div class="body">{{ $text }}</div></div>
    @endif
@endforeach

@if(! empty($note->prescribed_medicines))
    <div class="section">
        <h2>Prescribed medicines</h2>
        <table class="meds">
            <tr><th style="width:4%">#</th><th style="width:26%">Medicine</th><th style="width:16%">Dosage</th><th style="width:18%">Frequency</th><th style="width:14%">Duration</th><th>Instructions</th></tr>
            @foreach($note->prescribed_medicines as $i => $m)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $m['name'] ?? '' }}</strong></td>
                    <td>{{ $m['dosage'] ?? '–' }}</td>
                    <td>{{ $m['frequency'] ?? '–' }}</td>
                    <td>{{ $m['duration'] ?? '–' }}</td>
                    <td>{{ $m['instructions'] ?? '–' }}</td>
                </tr>
            @endforeach
        </table>
    </div>
@endif

@if(filled($note->follow_up_instructions) || $note->follow_up_date)
    <div class="section">
        <h2>Follow-up</h2>
        @if($note->follow_up_date)<div><strong>Follow-up date:</strong> {{ $note->follow_up_date->format('d M Y') }}</div>@endif
        @if(filled($note->follow_up_instructions))<div class="body">{{ $note->follow_up_instructions }}</div>@endif
    </div>
@endif

@if(filled($note->additional_notes))
    <div class="section"><h2>Additional notes</h2><div class="body">{{ $note->additional_notes }}</div></div>
@endif

<div class="section muted" style="margin-top:18px">
    Notes recorded {{ $note->created_at->setTimezone($timezone)->format('d M Y, H:i') }}
    @if($note->revision > 1) · last amended {{ $note->updated_at->setTimezone($timezone)->format('d M Y, H:i') }} (revision {{ $note->revision }})@endif
</div>
</body>
</html>
