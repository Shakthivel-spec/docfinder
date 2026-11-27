@extends('layouts.app')
@section('title', 'My profile')

@section('content')
    <x-page-header title="My profile" subtitle="Your name, email and profile photo." />

    <section class="card-pad max-w-xl space-y-5" data-profile>
        <div class="flex items-center gap-4">
            <x-avatar :name="$user->name" :src="$user->photoUrl()" size="h-20 w-20 text-2xl" />
            <div class="min-w-0">
                <p class="truncate text-lg font-semibold">{{ $user->name }}</p>
                <p class="truncate text-sm text-ink-soft">{{ $user->email }}</p>
                <p class="text-xs text-ink-muted">{{ ucfirst($user->role->value) }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('account.profile.photo') }}" enctype="multipart/form-data" class="space-y-3" data-once>
            @csrf
            <div>
                <label class="label" for="photo">Profile photo</label>
                <input id="photo" type="file" name="photo" required accept="image/png,image/jpeg,image/webp" class="block w-full text-sm file:mr-4 file:rounded-md file:border-0 file:bg-brand-50 file:px-4 file:py-2.5 file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                <p class="help">JPG, PNG or WebP, up to {{ rtrim(rtrim(number_format(\App\Services\ProfilePhotoService::limitMb(), 1), '0'), '.') }} MB.</p>
                @error('photo')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary">Upload photo</button>
        </form>

        @if ($user->photoUrl())
            <form method="POST" action="{{ route('account.profile.photo.destroy') }}" data-once>
                @csrf @method('DELETE')
                <button class="btn-secondary">Remove photo</button>
            </form>
        @endif

        @if (! $user->isPatient())
            <p class="text-sm"><a class="link" href="{{ route('account.security') }}">Two-step verification (security)</a></p>
        @endif
    </section>
@endsection
