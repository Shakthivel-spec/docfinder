<?php

namespace App\Services;

use App\Exceptions\BookingRuleException;
use App\Mail\VerificationCodeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Six-digit codes sent by email to prove someone owns an address (account registration, guest web booking).
 * Codes live 10 minutes, allow 5 wrong attempts, and an address can be sent at most 5 codes an hour. Only a keyed hash
 * of the code is kept, never the code itself.
 */
class EmailCodeService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const MAX_SENDS_PER_HOUR = 5;

    public function send(string $email, string $purpose, string $name = ''): void
    {
        $email = strtolower(trim($email));
        $key = $this->key($email, $purpose);

        $sends = (int) Cache::get($key.':sends', 0);
        if ($sends >= self::MAX_SENDS_PER_HOUR) {
            throw new BookingRuleException('too_many_codes', 'Too many codes were requested for this address. Please try again in an hour.', 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($key, ['hash' => $this->hash($code, $email, $purpose), 'attempts' => 0, 'expires' => now()->addMinutes(self::TTL_MINUTES)->timestamp], now()->addMinutes(self::TTL_MINUTES));
        Cache::put($key.':sends', $sends + 1, now()->addHour());

        Mail::to($email)->send(new VerificationCodeMail($code, $purpose, $name, self::TTL_MINUTES));
    }

    /** True once, for the right code: a used code is gone. */
    public function verify(string $email, string $purpose, string $code): bool
    {
        $email = strtolower(trim($email));
        $key = $this->key($email, $purpose);
        $data = Cache::get($key);
        if (! is_array($data) || ($data['expires'] ?? 0) < now()->timestamp) {
            return false;
        }
        if (($data['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return false;
        }

        if (hash_equals($data['hash'], $this->hash(trim($code), $email, $purpose))) {
            Cache::forget($key);

            return true;
        }

        $data['attempts']++;
        Cache::put($key, $data, max(1, $data['expires'] - now()->timestamp));

        return false;
    }

    private function key(string $email, string $purpose): string
    {
        return 'emailcode:'.$purpose.':'.sha1($email);
    }

    private function hash(string $code, string $email, string $purpose): string
    {
        return hash_hmac('sha256', $purpose.'|'.$email.'|'.$code, (string) config('app.key'));
    }
}
