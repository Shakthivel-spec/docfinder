<?php

namespace Tests\Unit;

use App\Services\Video\Agora\AccessToken2;
use PHPUnit\Framework\TestCase;

class AccessToken2Test extends TestCase
{
    private const APP_ID = '970CA35de60c44645bbae8a215061b33';

    private const CERT = '5CFd2fd1755d40ecb72977518be15d3b';

    /** Decode a token the way an Agora server would and verify its structure and signature. */
    private function decode(string $token): array
    {
        $this->assertStringStartsWith('007', $token);
        $content = zlib_decode(base64_decode(substr($token, 3), true));
        $this->assertNotFalse($content);

        $o = 0;
        $str = function () use ($content, &$o) {
            $len = unpack('v', substr($content, $o, 2))[1];
            $o += 2;
            $s = substr($content, $o, $len);
            $o += $len;

            return $s;
        };
        $u16 = function () use ($content, &$o) {
            $v = unpack('v', substr($content, $o, 2))[1];
            $o += 2;

            return $v;
        };
        $u32 = function () use ($content, &$o) {
            $v = unpack('V', substr($content, $o, 4))[1];
            $o += 4;

            return $v;
        };

        $signature = $str();
        $signingInfoStart = $o;
        $out = ['app_id' => $str(), 'issue_ts' => $u32(), 'expire' => $u32(), 'salt' => $u32(), 'services' => $u16()];
        $out['service_type'] = $u16();
        $privCount = $u16();
        $out['privileges'] = [];
        for ($i = 0; $i < $privCount; $i++) {
            $out['privileges'][$u16()] = $u32();
        }
        $out['channel'] = $str();
        $out['uid'] = $str();
        $out['signature'] = $signature;
        $out['signing_info'] = substr($content, $signingInfoStart);

        return $out;
    }

    public function test_token_round_trips_and_carries_channel_uid_and_privileges(): void
    {
        $token = AccessToken2::buildRtcToken(self::APP_ID, self::CERT, 'room_abc', 42, 3600, issueTs: 1700000000, salt: 12345);
        $d = $this->decode($token);

        $this->assertSame(self::APP_ID, $d['app_id']);
        $this->assertSame(1700000000, $d['issue_ts']);
        $this->assertSame(3600, $d['expire']);
        $this->assertSame(12345, $d['salt']);
        $this->assertSame(1, $d['services']);
        $this->assertSame(1, $d['service_type']); // RTC
        $this->assertSame('room_abc', $d['channel']);
        $this->assertSame('42', $d['uid']);
        $this->assertSame([1 => 3600, 2 => 3600, 3 => 3600, 4 => 3600], $d['privileges']);
    }

    public function test_signature_is_valid_only_for_the_right_certificate(): void
    {
        $token = AccessToken2::buildRtcToken(self::APP_ID, self::CERT, 'room_abc', 42, 3600, issueTs: 1700000000, salt: 12345);
        $d = $this->decode($token);

        $key = fn (string $cert) => hash_hmac('sha256', hash_hmac('sha256', $cert, pack('V', 1700000000), true), pack('V', 12345), true);

        $this->assertTrue(hash_equals($d['signature'], hash_hmac('sha256', $d['signing_info'], $key(self::CERT), true)));
        $this->assertFalse(hash_equals($d['signature'], hash_hmac('sha256', $d['signing_info'], $key('wrong-certificate-000000000000000'), true)));
    }

    public function test_tokens_for_different_rooms_or_users_differ(): void
    {
        $a = AccessToken2::buildRtcToken(self::APP_ID, self::CERT, 'room_a', 1, 3600, 1700000000, 1);
        $b = AccessToken2::buildRtcToken(self::APP_ID, self::CERT, 'room_b', 1, 3600, 1700000000, 1);
        $c = AccessToken2::buildRtcToken(self::APP_ID, self::CERT, 'room_a', 2, 3600, 1700000000, 1);

        $this->assertNotSame($a, $b);
        $this->assertNotSame($a, $c);
    }
}
