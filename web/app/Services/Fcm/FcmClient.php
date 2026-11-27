<?php

namespace App\Services\Fcm;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal Firebase Cloud Messaging HTTP v1 client (no SDK dependency).
 * Auth: service-account JWT (RS256) exchanged for a short-lived OAuth token.
 */
class FcmClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public const ANDROID_CHANNEL = 'doctorapp_default';

    /**
     * @return bool false when FCM reports the device token as unregistered (caller should delete it)
     */
    public function send(string $deviceToken, string $title, string $body, array $data = [], ?string $tag = null): bool
    {
        $projectId = config('doctorapp.fcm.project_id');
        if (! $projectId) {
            throw new RuntimeException('FCM_PROJECT_ID is not configured.');
        }

        $message = [
            'message' => [
                'token' => $deviceToken,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => array_map('strval', $data),
                'android' => [
                    'priority' => 'HIGH',
                    // Must match the channel the app creates (mobile: push_service.dart). A tag makes a newer message replace an older one.
                    'notification' => array_filter(['channel_id' => self::ANDROID_CHANNEL, 'tag' => $tag]),
                ],
                'apns' => ['headers' => ['apns-priority' => '10'], 'payload' => ['aps' => ['sound' => 'default']]],
            ],
        ];

        // Transient failures (FCM overloaded, 5xx, 429) are retried a few times with a short back-off.
        $attempts = 3;
        for ($i = 1; $i <= $attempts; $i++) {
            $response = Http::withToken($this->accessToken())->acceptJson()->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", $message);

            if ($response->successful()) {
                return true;
            }

            $status = $response->json('error.status');
            // Dead token: unregistered, or a malformed one (FCM answers INVALID_ARGUMENT "not a valid registration token").
            $deadToken = in_array($status, ['NOT_FOUND', 'UNREGISTERED'], true)
                || ($status === 'INVALID_ARGUMENT' && str_contains(strtolower((string) $response->json('error.message')), 'registration token'));
            if ($deadToken) {
                return false;
            }

            $retryable = $response->status() === 429 || $response->serverError() || in_array($status, ['UNAVAILABLE', 'INTERNAL', 'QUOTA_EXCEEDED'], true);
            if (! $retryable || $i === $attempts) {
                throw new RuntimeException("FCM rejected the message ({$response->status()} {$status}).");
            }
            usleep((int) config('doctorapp.fcm.retry_sleep_ms', 300) * 1000 * $i);
        }

        return false;
    }

    /** Reads the service-account file and obtains one OAuth token from Google (no message is sent). */
    public function checkCredentials(): string
    {
        if (! config('doctorapp.fcm.project_id')) {
            throw new RuntimeException('FCM_PROJECT_ID is not set.');
        }
        \Illuminate\Support\Facades\Cache::forget('fcm.access_token');
        $this->accessToken();

        return 'Google accepted the service account for project '.config('doctorapp.fcm.project_id').'.';
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', 3000, function () {
            $path = config('doctorapp.fcm.credentials');
            if (! $path || ! is_readable($path)) {
                throw new RuntimeException('FCM_CREDENTIALS does not point to a readable service-account file.');
            }

            $account = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            $now = time();
            $claims = [
                'iss' => $account['client_email'],
                'scope' => self::SCOPE,
                'aud' => $account['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ];

            $jwt = $this->signJwt($claims, $account['private_key']);

            $response = Http::asForm()->timeout(10)->post($claims['aud'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Could not obtain an FCM access token.');
            }

            return $response->json('access_token');
        });
    }

    private function signJwt(array $claims, string $privateKey): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims));

        if (! openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM service-account JWT.');
        }

        return $unsigned.'.'.$b64($signature);
    }
}
