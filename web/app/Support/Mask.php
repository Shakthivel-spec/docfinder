<?php

namespace App\Support;

/** Shows that a credential is set without revealing it. Used by every developer-panel screen. */
class Mask
{
    /** "d586••••••••" - the first few characters help recognise WHICH key it is, the rest is hidden. */
    public static function value(?string $secret, int $visible = 4): string
    {
        $secret = (string) $secret;
        if ($secret === '') {
            return 'not set';
        }
        if (mb_strlen($secret) <= $visible * 2) {
            return str_repeat('•', mb_strlen($secret));
        }

        return mb_substr($secret, 0, $visible).str_repeat('•', 8);
    }

    /** Secrets (passwords, private keys, client secrets) never show any character. */
    public static function secret(?string $secret): string
    {
        return filled($secret) ? 'set (hidden)' : 'not set';
    }
}
