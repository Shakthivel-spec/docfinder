<?php

namespace App\Services\Video\Agora;

/**
 * Agora "007" AccessToken2 builder for RTC (join channel + publish audio/video/data).
 *
 * Layout (all integers little-endian):
 *   "007" . base64( zlib( packString(signature) . signingInfo ) )
 *   signingInfo = packString(appId) . u32(issueTs) . u32(expire) . u32(salt) . u16(serviceCount) . services...
 *   signing key = HMAC(u32(salt), HMAC(u32(issueTs), appCertificate))
 *   signature   = HMAC(signingKey, signingInfo)
 *
 * NOTE: verified for internal consistency by tests (round-trip + signature check), but it has not
 * been exercised against Agora's servers in this repository: that needs real credentials.
 */
final class AccessToken2
{
    private const VERSION = '007';

    private const SERVICE_RTC = 1;

    public const PRIV_JOIN_CHANNEL = 1;

    public const PRIV_PUBLISH_AUDIO = 2;

    public const PRIV_PUBLISH_VIDEO = 3;

    public const PRIV_PUBLISH_DATA = 4;

    /**
     * @param  int  $expire  token lifetime in seconds
     * @param  int|null  $issueTs  injectable for deterministic tests
     * @param  int|null  $salt  injectable for deterministic tests
     */
    public static function buildRtcToken(
        string $appId,
        string $appCertificate,
        string $channel,
        int $uid,
        int $expire,
        ?int $issueTs = null,
        ?int $salt = null,
    ): string {
        $issueTs ??= time();
        $salt ??= random_int(1, 99999999);

        // Privilege expiries are durations relative to issueTs.
        $privileges = [
            self::PRIV_JOIN_CHANNEL => $expire,
            self::PRIV_PUBLISH_AUDIO => $expire,
            self::PRIV_PUBLISH_VIDEO => $expire,
            self::PRIV_PUBLISH_DATA => $expire,
        ];

        $service = self::u16(self::SERVICE_RTC).self::packMap($privileges)
            .self::packString($channel).self::packString($uid === 0 ? '' : (string) $uid);

        $signingInfo = self::packString($appId)
            .self::u32($issueTs).self::u32($expire).self::u32($salt)
            .self::u16(1).$service;

        $signingKey = hash_hmac('sha256', hash_hmac('sha256', $appCertificate, self::u32($issueTs), true), self::u32($salt), true);
        $signature = hash_hmac('sha256', $signingInfo, $signingKey, true);

        return self::VERSION.base64_encode(zlib_encode(self::packString($signature).$signingInfo, ZLIB_ENCODING_DEFLATE));
    }

    private static function u16(int $v): string
    {
        return pack('v', $v);
    }

    private static function u32(int $v): string
    {
        return pack('V', $v);
    }

    private static function packString(string $s): string
    {
        return self::u16(strlen($s)).$s;
    }

    /** @param array<int, int> $map */
    private static function packMap(array $map): string
    {
        ksort($map);
        $out = self::u16(count($map));
        foreach ($map as $k => $v) {
            $out .= self::u16($k).self::u32($v);
        }

        return $out;
    }
}
