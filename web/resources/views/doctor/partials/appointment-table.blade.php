@if ($rows->isEmpty())
    <x-empty-state icon="calendar" :title="$empty" />
@else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>When</th><th>Patient</th><th>Status</th><th>Reference</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($rows as $a)
                    <tr>
                        <td class="whitespace-nowrap">{{ $a->startsAtLocal()->format('D j M, g:i A') }}</td>
                        <td class="font-medium text-ink">{{ $a->patient->name }}</td>
                        <td><x-status-badge :status="$a->status" /></td>
                        <td class="font-mono text-xs">{{ $a->reference }}</td>
                        <td class="text-right"><a href="{{ route('doctor.appointments.show', $a->id) }}" class="btn-secondary btn-sm">Open</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
