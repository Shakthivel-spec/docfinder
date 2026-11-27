{{-- Install buttons. A store link is shown only when it is configured (APP_ANDROID_URL / APP_IOS_URL); otherwise the
     slot says so plainly instead of linking nowhere. --}}
@php
    // Android always goes through the download page (APK or Play Store, whichever is published). iOS only when configured.
    $androidUrl = app(\App\Services\AppRelease::class)->available() ? route('download') : null;
    $stores = [['Android', 'Download for Android', $androidUrl], ['iOS', 'Download for iPhone', $app['ios_url'] ?? null]];
    $any = collect($stores)->contains(fn ($s) => filled($s[2]));
@endphp
<div class="mt-5 flex flex-wrap gap-3" @if ($anchor ?? false) id="get-app" @endif>
    @foreach ($stores as [$os, $label, $url])
        @if (filled($url))
            <a href="{{ $url }}" class="btn-primary btn-lg" rel="noopener"><x-icon name="download" class="h-5 w-5" /> {{ $label }}</a>
        @endif
    @endforeach
    @unless ($any)
        <p class="inline-flex items-center gap-2 rounded-lg bg-brand-50 px-4 py-3 text-sm text-ink-soft"><x-icon name="smartphone" class="h-4 w-4 text-brand-700" /> The app is being prepared for release.</p>
    @endunless
</div>
