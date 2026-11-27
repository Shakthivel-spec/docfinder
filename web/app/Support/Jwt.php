<?php

namespace App\Support;

use RuntimeException;

/**
 * Verifies RS256 JSON Web Tokens (the Google and Microsoft ID tokens) against a provider's published public keys.
 * Only RS256 is accepted: "none" and symmetric algorithms are refused, so a forged token cannot choose a weaker check.
 * This class checks the SIGNATURE and the time claims; issuer, audience and the rest are checked by the caller, which knows
 * what to expect.
 */
final class Jwt
{
    /** Clock skew tolerated between us and the provider, in seconds. */
    private const LEEWAY = 60;

    /** @return array{header: array<string, mixed>, claims: array<string, mixed>} the token's parts, signature NOT checked */
    public static function parts(string $jwt): array
    {
        $segments = explode('.', $jwt);
        if (count($segments) !== 3) {
            throw new RuntimeException('Malformed token.');
        }
        $header = json_decode(self::b64($segments[0]), true);
        $claims = json_decode(self::b64($segments[1]), true);
        if (! is_array($header) || ! is_array($claims)) {
            throw new RuntimeException('Malformed token.');
        }

        return ['header' => $header, 'claims' => $claims];
    }

    /**
     * @param  callable(string): ?string  $keyFor  returns the PEM public key (or certificate) for a key id, or null when unknown
     * @return array<string, mixed> the verified claims
     */
    public static function verify(string $jwt, callable $keyFor): array
    {
        ['header' => $header, 'claims' => $claims] = self::parts($jwt);

        if (($header['alg'] ?? null) !== 'RS256') {
            throw new RuntimeException('Unsupported token algorithm.');
        }
        $kid = (string) ($header['kid'] ?? '');
        $pem = $kid !== '' ? $keyFor($kid) : null;
        if (! $pem) {
            throw new RuntimeException('Unknown signing key.');
        }

        [$h, $p, $s] = explode('.', $jwt);
        $key = openssl_pkey_get_public($pem);
        if ($key === false || openssl_verify($h.'.'.$p, self::b64($s), $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('The token signature is not valid.');
        }

        $now = time();
        if (! isset($claims['exp']) || (int) $claims['exp'] < $now - self::LEEWAY) {
            throw new RuntimeException('The token has expired.');
        }
        if (isset($claims['nbf']) && (int) $claims['nbf'] > $now + self::LEEWAY) {
            throw new RuntimeException('The token is not valid yet.');
        }
        if (isset($claims['iat']) && (int) $claims['iat'] > $now + self::LEEWAY * 5) {
            throw new RuntimeException('The token was issued in the future.');
        }

        return $claims;
    }

    /** PEM public key from a JSON Web Key's modulus (n) and exponent (e), both base64url. */
    public static function pemFromJwk(string $n, string $e): string
    {
        $int = function (string $bin): string {
            if ($bin === '' || ord($bin[0]) > 0x7f) {
                $bin = "\x00".$bin;
            }

            return "\x02".self::len(strlen($bin)).$bin;
        };
        $rsaKey = $int(self::b64($n)).$int(self::b64($e));
        $rsaKey = "\x30".self::len(strlen($rsaKey)).$rsaKey;
        $bitString = "\x03".self::len(strlen($rsaKey) + 1)."\x00".$rsaKey;
        $algorithm = hex2bin('300d06092a864886f70d0101010500'); // rsaEncryption, NULL
        $spki = "\x30".self::len(strlen($algorithm.$bitString)).$algorithm.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function len(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    private static function b64(string $segment): string
    {
        $out = base64_decode(strtr($segment, '-_', '+/').str_repeat('=', (4 - strlen($segment) % 4) % 4), true);
        if ($out === false) {
            throw new RuntimeException('Malformed token.');
        }

        return $out;
    }
}
