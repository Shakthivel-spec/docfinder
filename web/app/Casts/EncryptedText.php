<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts a text column at rest (APP_KEY) so a database dump or backup does not expose it. Values are stored as "enc:v1:<payload>".
 * A value without that prefix is read as it is, so rows written before encryption was switched on keep working until
 * `php artisan chat:encrypt-existing` converts them.
 */
class EncryptedText implements CastsAttributes
{
    public const PREFIX = 'enc:v1:';

    public static function isEncrypted(?string $stored): bool
    {
        return is_string($stored) && str_starts_with($stored, self::PREFIX);
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || ! self::isEncrypted($value)) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
        } catch (DecryptException) {
            // The key was rotated or the row damaged: show nothing rather than ciphertext or a crash.
            return '';
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::isEncrypted($value) ? $value : self::PREFIX.Crypt::encryptString((string) $value);
    }
}
