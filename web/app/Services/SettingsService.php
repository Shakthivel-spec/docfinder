<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Admin-editable platform settings layered over config('doctorapp.defaults').
 * Registered as a singleton; values are cached and the cache is cleared on write.
 */
class SettingsService
{
    private const CACHE_KEY = 'doctorapp.settings';

    /** @var array<string, mixed>|null */
    private ?array $resolved = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $stored = Cache::remember(self::CACHE_KEY, 3600, function () {
            return Setting::query()->pluck('value', 'key')->all();
        });

        return $this->resolved = array_merge(config('doctorapp.defaults'), $stored);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key, 0);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key, false);
    }

    public function timezone(): string
    {
        return (string) $this->get('timezone', 'Asia/Kolkata');
    }

    public function currency(): string
    {
        return (string) $this->get('currency', 'INR');
    }

    /** @return list<string> */
    public function enabledModes(): array
    {
        return array_values((array) $this->get('enabled_modes', ['video']));
    }

    public function paymentsEnabled(): bool
    {
        return $this->bool('payments_enabled');
    }

    /**
     * Persist settings. Only keys that exist in the defaults are accepted.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): void
    {
        $allowed = array_keys(config('doctorapp.defaults'));

        foreach ($values as $key => $value) {
            if (in_array($key, $allowed, true)) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->resolved = null;
    }
}
