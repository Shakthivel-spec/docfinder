@extends('layouts.app')
@section('title', 'App download')

@section('content')
    <x-page-header title="App download page">
        <a href="{{ route('download') }}" target="_blank" rel="noopener" class="btn-secondary btn-sm"><x-icon name="external-link" class="h-4 w-4" /> View public page</a>
    </x-page-header>
    <p class="-mt-2 mb-6 max-w-3xl text-sm text-ink-muted">What visitors see at <strong>{{ route('download') }}</strong>. Until the Play Store listing exists, publish the APK. When the Play Store link is added later, the page leads with it and keeps the APK as an alternative: no redesign needed.</p>

    <form method="POST" action="{{ route('admin.app-release.update') }}" data-once class="card-pad max-w-3xl space-y-5">
        @csrf @method('PUT')
        <label class="flex items-center gap-3 text-sm font-medium text-ink">
            <input type="checkbox" name="download_enabled" value="1" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @checked(old('download_enabled', $r['download_enabled']))>
            Downloads are available
        </label>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-field name="apk_url" type="url" label="APK download URL (https)" :value="$r['apk_url']" class="sm:col-span-2" placeholder="https://downloads.your-domain.com/DoctorAround-1.0.0.apk" help="A public https address. IP addresses, localhost and internal hosts are rejected." />
            <x-field name="play_store_url" type="url" label="Google Play URL (when available)" :value="$r['play_store_url']" class="sm:col-span-2" placeholder="https://play.google.com/store/apps/details?id=…" />
            <x-field name="version" label="Current version" :value="$r['version']" placeholder="1.0.0" />
            <x-field name="released_on" type="date" label="Released on" :value="$r['released_on']" />
            <x-field name="size_mb" type="number" step="0.1" min="0.1" label="File size (MB)" :value="$r['size_mb']" />
            <x-field name="min_android" label="Minimum Android" :value="$r['min_android']" />
            <x-field name="sha256" label="SHA-256 checksum (optional)" :value="$r['sha256']" class="sm:col-span-2" help="Lets people verify the file. Run: certutil -hashfile DoctorAround.apk SHA256" />
        </div>
        <x-textarea name="release_notes" label="Release notes" :value="$r['release_notes']" rows="5" maxlength="2000" help="One change per line." />
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm {{ $available ? 'text-emerald-700' : 'text-ink-muted' }}">{{ $available ? 'The page is currently offering a download.' : 'The page currently says the app is being prepared.' }}</p>
            <button class="btn-primary">Save</button>
        </div>
    </form>
@endsection
