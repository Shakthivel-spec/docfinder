<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentGatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for PhonePe Standard Checkout (PG v2, OAuth). Endpoints, headers and field names follow
 * developer.phonepe.com (checked 2026-11-10, see docs/INTEGRATIONS.md):
 *
 *   POST {identity}/v1/oauth/token          form: client_id, client_version, client_secret, grant_type=client_credentials
 *   POST {pg}/checkout/v2/sdk/order         mobile SDK order -> orderId, token
 *   POST {pg}/checkout/v2/pay               website checkout -> redirectUrl
 *   GET  {pg}/checkout/v2/order/{id}/status
 *   POST {pg}/payments/v2/refund            GET {pg}/payments/v2/refund/{id}/status
 *
 * All calls after the token use `Authorization: O-Bearer <token>`. Amounts are in paise. Nothing here ever logs a
 * secret or token; callers log {@see redact()}ed summaries.
 */
class PhonePeClient
{
    private const HOSTS = [
        'sandbox' => ['pg' => 'https://api-preprod.phonepe.com/apis/pg-sandbox', 'identity' => 'https://api-preprod.phonepe.com/apis/pg-sandbox'],
        'production' => ['pg' => 'https://api.phonepe.com/apis/pg', 'identity' => 'https://api.phonepe.com/apis/identity-manager'],
    ];

    public function isConfigured(): bool
    {
        return filled(config('doctorapp.phonepe.client_id'))
            && filled(config('doctorapp.phonepe.client_secret'))
            && filled(config('doctorapp.phonepe.client_version'))
            && filled(config('doctorapp.phonepe.merchant_id'));
    }

    public function environment(): string
    {
        return config('doctorapp.phonepe.env') === 'production' ? 'production' : 'sandbox';
    }

    /** One real OAuth token request (bypassing the cache): proves the client id / secret / version are accepted. */
    public function checkCredentials(): string
    {
        $this->assertConfigured();
        Cache::forget($this->tokenKey());
        $this->token();

        return 'PhonePe accepted the credentials ('.$this->environment().' environment).';
    }

    /**
     * Creates the order the mobile SDK pays. Returns PhonePe's orderId, the SDK `token`, and the expiry.
     *
     * @param  array<string, string>  $meta
     * @return array{order_id: string, token: string, state: ?string, expire_at: mixed, raw: array<string, mixed>}
     */
    public function createSdkOrder(string $merchantOrderId, int $amountPaise, int $expireAfterSeconds, array $meta = []): array
    {
        $body = [
            'merchantOrderId' => $merchantOrderId,
            'amount' => $amountPaise,
            'expireAfter' => max(300, min(3600, $expireAfterSeconds)),
            'metaInfo' => array_slice($meta, 0, 5),
            'paymentFlow' => ['type' => 'PG_CHECKOUT'],
        ];
        $data = $this->send('post', '/checkout/v2/sdk/order', $body);

        if (blank($data['orderId'] ?? null) || blank($data['token'] ?? null)) {
            throw new PaymentGatewayException('Create order response had no orderId/token', 200);
        }

        return ['order_id' => $data['orderId'], 'token' => $data['token'], 'state' => $data['state'] ?? null, 'expire_at' => $data['expireAt'] ?? null, 'raw' => $this->redact($data)];
    }

    /**
     * Website checkout: the browser is sent to the returned URL.
     *
     * @return array{order_id: ?string, redirect_url: string, state: ?string, raw: array<string, mixed>}
     */
    public function createWebPayment(string $merchantOrderId, int $amountPaise, int $expireAfterSeconds, string $redirectUrl, array $meta = []): array
    {
        $data = $this->send('post', '/checkout/v2/pay', [
            'merchantOrderId' => $merchantOrderId,
            'amount' => $amountPaise,
            'expireAfter' => max(300, min(3600, $expireAfterSeconds)),
            'metaInfo' => array_slice($meta, 0, 5),
            'paymentFlow' => ['type' => 'PG_CHECKOUT', 'merchantUrls' => ['redirectUrl' => $redirectUrl]],
        ]);

        if (blank($data['redirectUrl'] ?? null)) {
            throw new PaymentGatewayException('Pay response had no redirectUrl', 200);
        }

        return ['order_id' => $data['orderId'] ?? null, 'redirect_url' => $data['redirectUrl'], 'state' => $data['state'] ?? null, 'raw' => $this->redact($data)];
    }

    /**
     * The authoritative state of an order. Only the root-level `state` is read (PENDING | COMPLETED | FAILED).
     *
     * @return array{state: string, amount: ?int, transaction_id: ?string, failure_code: ?string, raw: array<string, mixed>}
     */
    public function orderStatus(string $merchantOrderId): array
    {
        $data = $this->send('get', '/checkout/v2/order/'.rawurlencode($merchantOrderId).'/status');
        $detail = is_array($data['paymentDetails'][0] ?? null) ? $data['paymentDetails'][0] : [];

        return [
            'state' => strtoupper((string) ($data['state'] ?? 'PENDING')),
            'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
            'transaction_id' => $detail['transactionId'] ?? null,
            'failure_code' => $detail['errorCode'] ?? ($data['errorCode'] ?? null),
            'raw' => $this->redact($data),
        ];
    }

    /** @return array{state: string, raw: array<string, mixed>} */
    public function refund(string $merchantRefundId, string $originalMerchantOrderId, int $amountPaise): array
    {
        $data = $this->send('post', '/payments/v2/refund', [
            'merchantRefundId' => $merchantRefundId,
            'originalMerchantOrderId' => $originalMerchantOrderId,
            'amount' => $amountPaise,
        ]);

        return ['state' => strtoupper((string) ($data['state'] ?? 'PENDING')), 'raw' => $this->redact($data)];
    }

    /** @return array{state: string, raw: array<string, mixed>} PENDING | CONFIRMED | COMPLETED | FAILED */
    public function refundStatus(string $merchantRefundId): array
    {
        $data = $this->send('get', '/payments/v2/refund/'.rawurlencode($merchantRefundId).'/status');

        return ['state' => strtoupper((string) ($data['state'] ?? 'PENDING')), 'raw' => $this->redact($data)];
    }

    // --- transport ---------------------------------------------------------

    /** @return array<string, mixed> */
    private function send(string $method, string $path, ?array $json = null): array
    {
        $this->assertConfigured();

        try {
            $response = $this->http($this->token())->{$method}($this->host('pg').$path, $json ?? []);
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Could not reach PhonePe: '.$e->getMessage());
        }

        if ($response->status() === 401) {
            // Token revoked or expired early: fetch a fresh one once.
            Cache::forget($this->tokenKey());
            try {
                $response = $this->http($this->token())->{$method}($this->host('pg').$path, $json ?? []);
            } catch (ConnectionException $e) {
                throw new PaymentGatewayException('Could not reach PhonePe: '.$e->getMessage());
            }
        }

        return $this->decode($response);
    }

    private function http(string $token): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'O-Bearer '.$token])
            ->acceptJson()->asJson()->timeout((int) config('doctorapp.phonepe.timeout_seconds', 15))->connectTimeout(8);
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            $code = is_array($data) ? ($data['code'] ?? $data['errorCode'] ?? null) : null;
            throw new PaymentGatewayException('PhonePe answered HTTP '.$response->status().($code ? " ({$code})" : ''), $response->status());
        }

        return $data;
    }

    private function token(): string
    {
        // Cached for a conservative 10 minutes (PhonePe's token lives longer); a 401 forces a refresh in send().
        return Cache::remember($this->tokenKey(), now()->addMinutes(10), function () {
            try {
                $response = Http::asForm()->acceptJson()->timeout(15)->connectTimeout(8)->post($this->host('identity').'/v1/oauth/token', [
                    'client_id' => config('doctorapp.phonepe.client_id'),
                    'client_version' => config('doctorapp.phonepe.client_version'),
                    'client_secret' => config('doctorapp.phonepe.client_secret'),
                    'grant_type' => 'client_credentials',
                ]);
            } catch (ConnectionException $e) {
                throw new PaymentGatewayException('Could not reach PhonePe auth: '.$e->getMessage());
            }

            $data = $response->json();
            if (! $response->successful() || blank($data['access_token'] ?? null)) {
                throw new PaymentGatewayException('PhonePe auth failed (HTTP '.$response->status().'). Check the client id, secret and version.', $response->status());
            }

            return $data['access_token'];
        });
    }

    private function tokenKey(): string
    {
        return 'phonepe.token.'.sha1(config('doctorapp.phonepe.env').'|'.config('doctorapp.phonepe.client_id'));
    }

    private function host(string $which): string
    {
        return self::HOSTS[$this->environment()][$which];
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException('PhonePe credentials are not configured.', null, notConfigured: true);
        }
    }

    /**
     * Drops anything token-like before a gateway response is stored or logged.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->redact($value);
            } elseif (is_string($key) && preg_match('/token|secret|password|authorization|signature/i', $key)) {
                $data[$key] = '[redacted]';
            }
        }

        return $data;
    }
}
