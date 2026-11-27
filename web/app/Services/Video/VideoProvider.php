<?php

namespace App\Services\Video;

/**
 * Boundary between the platform and a third-party real-time video provider.
 * Implementations only mint short-lived, room-scoped credentials; provider secrets
 * never leave the server.
 */
interface VideoProvider
{
    public function name(): string;

    /** True when every credential this provider needs is present in configuration. */
    public function isConfigured(): bool;

    /**
     * @return array{app_id: string, channel: string, uid: int, token: string, expires_at: int}
     *                                                                                           (provider-specific keys may be added; expires_at is a unix timestamp)
     */
    public function issueCredentials(string $roomId, int $uid, int $ttlSeconds): array;
}
