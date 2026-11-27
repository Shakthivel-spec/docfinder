<div class="table-wrap mt-3">
    <table class="table">
        <thead><tr><th>When</th><th>Doctor</th><th>Status</th><th>Reference</th><th></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($rows as $a)
                <tr>
                    <td class="whitespace-nowrap">{{ $a->startsAtLocal()->format('D j M, g:i A') }}</td>
                    <td class="font-medium text-ink">{{ $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name }}</td>
                    <td><x-status-badge :status="$a->status" /></td>
                    <td class="font-mono text-xs">{{ $a->reference }}</td>
                    <td class="text-right"><a href="{{ route('patient.appointments.show', $a->id) }}" class="btn-secondary btn-sm">Open</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
