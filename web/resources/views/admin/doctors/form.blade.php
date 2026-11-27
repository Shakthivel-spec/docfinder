@extends(request()->ajax() ? 'layouts.modal' : 'layouts.app')
@section('title', $doctor ? 'Edit doctor' : 'Add doctor')

@section('content')
    @php($editing = (bool) $doctor)
    <x-page-header :title="$editing ? 'Edit '.$doctor->name : 'Add a doctor'" />

    <form method="POST" enctype="multipart/form-data" data-once class="max-w-3xl space-y-6"
          action="{{ $editing ? route('admin.doctors.update', $doctor) : route('admin.doctors.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card-pad space-y-5">
            <h2 class="section-title">Account</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field name="name" label="Full name" :value="$doctor?->name" required />
                <x-field name="title" label="Title" :value="$profile?->title" placeholder="Dr." help="Shown before the name, e.g. “Dr.”" />
                <x-field name="email" type="email" label="Email" :value="$doctor?->email" required help="Invitation and notifications go here." />
                <x-field name="phone" type="tel" label="Phone" :value="$doctor?->phone" />
                @if (auth()->user()->isSuperAdmin() && ! $doctor)
                    <x-select name="hospital_id" label="Hospital" required :options="$hospitals->pluck('name', 'id')->all()" placeholder="Choose a hospital" />
                @endif
            </div>
        </section>

        <section class="card-pad space-y-5">
            <h2 class="section-title">Professional profile</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-select name="specialty_id" label="Specialty" required :options="$specialties->pluck('name', 'id')->all()" :value="$profile?->specialty_id" placeholder="Choose…" />
                <x-field name="experience_years" type="number" label="Years of experience" :value="$profile?->experience_years ?? 0" min="0" max="70" required />
                <x-field name="qualifications" label="Qualifications" :value="$profile?->qualifications" required class="sm:col-span-2" placeholder="MBBS, MD (Psychiatry)" />
                <x-field name="license_number" label="Licence / registration number" :value="$profile?->license_number" class="sm:col-span-2" help="Internal use only; not shown to patients." />
            </div>
            <x-textarea name="bio" label="Bio" :value="$profile?->bio" rows="4" maxlength="3000" />
            <div>
                <label class="label" for="photo">Profile photo</label>
                <input id="photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm file:mr-4 file:rounded-md file:border-0 file:bg-brand-50 file:px-4 file:py-2.5 file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                <p class="help">JPG, PNG or WebP, up to 2 MB.</p>
                @error('photo')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card-pad space-y-5">
            <h2 class="section-title">Consultation settings</h2>
            <div class="grid gap-5 sm:grid-cols-3">
                <x-field name="consultation_fee" type="number" label="Fee ({{ app(\App\Services\SettingsService::class)->currency() }})" :value="$profile?->consultation_fee ?? 0" min="0" required />
                <x-field name="duration_minutes" type="number" label="Session length (min)" :value="$profile?->duration_minutes ?? $defaultDuration" min="5" max="240" required />
                <x-field name="buffer_minutes" type="number" label="Buffer after session (min)" :value="$profile?->buffer_minutes ?? 0" min="0" max="120" required help="Gap kept free after each booking." />
            </div>

            <fieldset>
                <legend class="label">Consultation types offered</legend>
                @php($selectedModes = old('consultation_modes', $profile?->consultation_modes ?? ['video']))
                <div class="flex flex-wrap gap-2">
                    @foreach ($modes as $value => $label)
                        <label class="cursor-pointer">
                            <input type="checkbox" name="consultation_modes[]" value="{{ $value }}" class="peer sr-only" @checked(in_array($value, $selectedModes, true))>
                            <span class="inline-flex min-h-[44px] items-center rounded-md border border-slate-300 px-4 text-sm font-medium peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('consultation_modes')<p class="field-error">{{ $message }}</p>@enderror
                <p class="help">Only types enabled in Settings are offered.</p>
            </fieldset>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-select name="approval_status" label="Profile status" required :options="['approved' => 'Approved (bookable)', 'pending' => 'Pending review', 'rejected' => 'Rejected']" :value="$profile?->approval_status ?? 'approved'" />
                <div class="flex items-end">
                    <label class="flex min-h-[44px] items-center gap-3 text-sm">
                        <input type="checkbox" name="can_manage_availability" value="1" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('can_manage_availability', $profile?->can_manage_availability ?? true))>
                        Doctor may manage their own availability
                    </label>
                </div>
            </div>

            @unless ($editing)
                <label class="flex items-start gap-3 rounded-md bg-slate-50 p-4 text-sm">
                    <input type="checkbox" name="default_hours" value="1" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('default_hours', true))>
                    <span><strong>Set default hours</strong><br><span class="text-ink-soft">Monday–Friday 09:00–17:00 with a 13:00–14:00 break. You can fine-tune it afterwards.</span></span>
                </label>
            @endunless
        </section>

        <div class="flex justify-end gap-3">
            <a data-modal-close href="{{ $editing ? route('admin.doctors.show', $doctor) : route('admin.doctors.index') }}" class="btn-secondary">Cancel</a>
            <button class="btn-primary">{{ $editing ? 'Save changes' : 'Create doctor & send invitation' }}</button>
        </div>
    </form>
@endsection
