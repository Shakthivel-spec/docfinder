{{-- Shared weekly-hours + time-off editor (doctor portal and admin).
     Expects: $hours, $breaks, $canManage, $timeOff, $timezone, $duration, $updateUrl, $timeOffStoreUrl, $timeOffDestroyUrl (callable id => url) --}}
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ $updateUrl }}" class="space-y-4 lg:col-span-2" data-once
          x-data="availabilityEditor({ hours: @js($hours), breaks: @js($breaks), canManage: @js($canManage) })">
        @csrf @method('PUT')

        <div class="alert-info text-xs"><x-icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
            <p>Sessions are {{ $duration }} minutes. Slots are created automatically inside each working window; breaks are removed from bookable time. Existing bookings are never changed by edits here.</p></div>

        <template x-for="day in days" :key="day.id">
            <div class="card-pad">
                <div class="flex items-center justify-between gap-3">
                    <label class="flex items-center gap-3">
                        <input type="checkbox" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" :checked="isOpen(day.id)" :disabled="!canManage" @change="toggleDay(day.id)">
                        <span class="font-semibold" x-text="day.name"></span>
                    </label>
                    <span class="text-sm text-ink-muted" x-show="!isOpen(day.id)">Closed</span>
                    <button type="button" class="text-xs font-medium text-brand-700 hover:underline" x-show="isOpen(day.id) && canManage" @click="copyToAll(day.id)">Copy to all days</button>
                </div>

                <div class="mt-4 space-y-4" x-show="isOpen(day.id)">
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted">Working hours</p>
                        <template x-for="row in rows(hours, day.id)" :key="row.index">
                            <div class="mb-2 flex items-center gap-2">
                                <input type="time" class="input !w-36" x-model="row.r.start_time" :disabled="!canManage" aria-label="Start time">
                                <span class="text-ink-muted">to</span>
                                <input type="time" class="input !w-36" x-model="row.r.end_time" :disabled="!canManage" aria-label="End time">
                                <button type="button" class="flex h-11 w-11 items-center justify-center rounded-md text-slate-400 hover:bg-rose-50 hover:text-rose-600" x-show="canManage" @click="remove('hours', row.index)" aria-label="Remove window"><x-icon name="trash" class="h-4 w-4" /></button>
                            </div>
                        </template>
                        <button type="button" class="text-sm font-medium text-brand-700 hover:underline" x-show="canManage" @click="addWindow(day.id)">+ Add window</button>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted">Breaks</p>
                        <template x-for="row in rows(breaks, day.id)" :key="row.index">
                            <div class="mb-2 flex items-center gap-2">
                                <input type="time" class="input !w-36" x-model="row.r.start_time" :disabled="!canManage" aria-label="Break start">
                                <span class="text-ink-muted">to</span>
                                <input type="time" class="input !w-36" x-model="row.r.end_time" :disabled="!canManage" aria-label="Break end">
                                <button type="button" class="flex h-11 w-11 items-center justify-center rounded-md text-slate-400 hover:bg-rose-50 hover:text-rose-600" x-show="canManage" @click="remove('breaks', row.index)" aria-label="Remove break"><x-icon name="trash" class="h-4 w-4" /></button>
                            </div>
                        </template>
                        <button type="button" class="text-sm font-medium text-brand-700 hover:underline" x-show="canManage" @click="addBreak(day.id)">+ Add break</button>
                    </div>
                </div>
            </div>
        </template>

        <template x-for="(h, i) in hours" :key="'h'+i">
            <span><input type="hidden" :name="`hours[${i}][weekday]`" :value="h.weekday"><input type="hidden" :name="`hours[${i}][start_time]`" :value="h.start_time"><input type="hidden" :name="`hours[${i}][end_time]`" :value="h.end_time"></span>
        </template>
        <template x-for="(b, i) in breaks" :key="'b'+i">
            <span><input type="hidden" :name="`breaks[${i}][weekday]`" :value="b.weekday"><input type="hidden" :name="`breaks[${i}][start_time]`" :value="b.start_time"><input type="hidden" :name="`breaks[${i}][end_time]`" :value="b.end_time"></span>
        </template>
        @if ($errors->has('hours') || $errors->has('hours.*') || $errors->has('breaks.*'))
            <p class="field-error">{{ $errors->first('hours') ?: ($errors->first('hours.*') ?: $errors->first('breaks.*')) }}</p>
        @endif

        @if ($canManage)
            {{-- A change that would leave booked appointments outside the new hours is refused until this is ticked: bookings are never cancelled by a schedule change. --}}
            <label class="flex items-start gap-3 rounded-xl border border-line bg-slate-50 p-3 text-sm">
                <input type="checkbox" name="acknowledge_conflicts" value="1" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('acknowledge_conflicts'))>
                <span><strong>Keep existing bookings that fall outside these hours.</strong><br><span class="text-ink-soft">If any upcoming appointment would no longer be covered, saving is refused until you tick this (or cancel those appointments first). Booked appointments are never cancelled or moved automatically; you and those patients are notified.</span></span>
            </label>
            <div class="flex justify-end"><button class="btn-primary">Save weekly hours</button></div>
        @endif
    </form>

    <aside class="space-y-4">
        <div class="card-pad">
            <h2 class="section-title">Time off</h2>
            <p class="mt-1 text-sm text-ink-soft">Block dates when the doctor is unavailable (leave, conferences). Times are in {{ $timezone }}.</p>

            @if ($canManage)
                <form method="POST" action="{{ $timeOffStoreUrl }}" class="mt-4 space-y-3" data-once>
                    @csrf
                    <x-field name="from_date" type="date" label="From" required min="{{ now($timezone)->toDateString() }}" />
                    <x-field name="to_date" type="date" label="To" required min="{{ now($timezone)->toDateString() }}" />
                    <x-field name="reason" label="Reason (optional)" maxlength="255" />
                    <button class="btn-secondary w-full">Block these dates</button>
                </form>
            @endif
        </div>

        <div class="card-pad">
            <h3 class="text-sm font-semibold">Upcoming time off</h3>
            @forelse ($timeOff as $t)
                <div class="mt-3 flex items-start justify-between gap-3 border-t border-slate-100 pt-3 text-sm first:mt-2 first:border-0 first:pt-0">
                    <div>
                        <p class="font-medium">{{ $t->starts_at->setTimezone($timezone)->format('j M') }} – {{ $t->ends_at->setTimezone($timezone)->format('j M Y') }}</p>
                        @if ($t->reason)<p class="text-xs text-ink-muted">{{ $t->reason }}</p>@endif
                    </div>
                    @if ($canManage)
                        <form method="POST" action="{{ $timeOffDestroyUrl($t->id) }}">@csrf @method('DELETE')<button class="text-xs font-medium text-rose-600 hover:underline">Remove</button></form>
                    @endif
                </div>
            @empty
                <p class="mt-2 text-sm text-ink-muted">None scheduled.</p>
            @endforelse
        </div>
    </aside>
</div>
