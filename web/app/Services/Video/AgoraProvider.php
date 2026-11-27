<?php

namespace App\Services\Video;

use App\Services\Video\Agora\AccessToken2;

class AgoraProvider implements VideoProvider
{
    public function __construct(
        private readonly ?string $appId,
        private readonly ?string $appCertificate,
    ) {}

    public function name(): string
    {
        return 'agora';
    }

    public function isConfigured(): bool
    {
        return filled($this->appId) && filled($this->appCertificate);
    }

    public function issueCredentials(string $roomId, int $uid, int $ttlSeconds): array
    {
        $token = AccessToken2::buildRtcToken($this->appId, $this->appCertificate, $roomId, $uid, $ttlSeconds);

        return [
            'app_id' => $this->appId, // public identifier, safe for clients
            'channel' => $roomId,
            'uid' => $uid,
            'token' => $token,
            'expires_at' => time() + $ttlSeconds,
        ];
    }
}
