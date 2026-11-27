<?php

namespace App\Services;

use App\Models\Setting;

/**
 * The mobile app's public release information (APK link, Play Store link, version, notes). Edited by the super admin
 * in the developer area and shown on the public /download page. The Play Store link can be filled in later without
 * touching the page: when it exists the page leads with it and keeps the APK as the secondary option.
 *
 * The APK URL is validated: HTTPS only, a public host name (no localhost, IP address or private network), so an
 * internal or development address can never be published.
 */
class AppRelease
{
    public const KEY = 'app_release';

    public const FIELDS = ['download_enabled', 'apk_url', 'play_store_url', 'version', 'min_android', 'size_mb', 'released_on', 'release_notes', 'sha256'];

    /** @return array<string, mixed> */
    public function get(): array
    {
        $stored = (array) (Setting::query()->where('key', self::KEY)->value('value') ?? []);

        return array_merge([
            'download_enabled' => false,
            // APP_ANDROID_URL (older config) still works as the APK link until the release is edited.
            'apk_url' => (string) config('doctorapp.app.android_url'),
            'play_store_url' => '',
            'version' => '',
            'min_android' => 'Android 8.0 (API 26) or newer',
            'size_mb' => null,
            'released_on' => null,
            'release_notes' => '',
            'sha256' => '',
        ], $stored, $this->legacyEnabled($stored));
    }

    /** @param array<string, mixed> $stored */
    private function legacyEnabled(array $stored): array
    {
        // With only APP_ANDROID_URL set (nothing saved yet) the page keeps working as before.
        return $stored === [] && filled(config('doctorapp.app.android_url')) ? ['download_enabled' => true] : [];
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => array_intersect_key($values, array_flip(self::FIELDS))]);
    }

    public function apkAvailable(): bool
    {
        $r = $this->get();

        return (bool) $r['download_enabled'] && $this->isSafePublicUrl((string) $r['apk_url']);
    }

    public function playAvailable(): bool
    {
        $r = $this->get();

        return (bool) $r['download_enabled'] && $this->isSafePublicUrl((string) $r['play_store_url']);
    }

    /** Is anything downloadable at all? */
    public function available(): bool
    {
        return $this->apkAvailable() || $this->playAvailable();
    }

    /** HTTPS with a real public host name: never http, localhost, an IP address, a private/reserved range or a bare host. */
    public function isSafePublicUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower($parts['host']);

        if (filter_var($host, FILTER_VALIDATE_IP) || str_contains($host, ':')) {
            return false; // IP literals (v4/v6)
        }
        if (! str_contains($host, '.') || preg_match('/(^|\.)(localhost|local|internal|lan|test|invalid|example)$/', $host)) {
            return false;
        }
        // Reject hosts that resolve nowhere public only when DNS answers; a name that does not resolve is allowed
        // (a CDN may not be reachable from the server), but one that resolves to a private address is not.
        $ip = gethostbyname($host);
        if ($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        return true;
    }
}
