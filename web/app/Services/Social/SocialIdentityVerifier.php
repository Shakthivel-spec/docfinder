<?php

namespace App\Services\Social;

use App\Support\Jwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Turns "a person signed in with Google / Microsoft" into a VERIFIED identity (provider, stable subject id, email, name).
 * Nothing the client says is trusted: an ID token is accepted only when its signature checks out against the provider's
 * published keys and its issuer, audience, expiry (and, for Microsoft, directory) match what this deployment is configured for.
 * The client secrets stay on the server: the authorisation-code exchange happens here, never in the app or the browser.
 */
class SocialIdentityVerifier
{
    /** Microsoft's fixed directory id for personal (consumer) accounts. */
    public const MICROSOFT_CONSUMER_TENANT = '9188040d-6c67-4c5d-b112-36a3a21ba6b4';

    public const PROVIDERS = ['google' => 'Google', 'microsoft' => 'Microsoft'];

    public function configured(string $provider): bool
    {
        $c = (array) config("services.{$provider}");

        return isset(self::PROVIDERS[$provider]) && filled($c['client_id'] ?? null) && filled($c['client_secret'] ?? null);
    }

    /** Can an ID token for this provider be verified here? (needs only the client id: no secret) */
    public function canVerifyTokens(string $provider): bool
    {
        return isset(self::PROVIDERS[$provider]) && $this->audiences($provider) !== [];
    }

    // --- the browser / app redirect flow -----------------------------------------------------------------------

    public function authorizeUrl(string $provider, string $redirectUri, string $state, string $nonce): string
    {
        $c = (array) config("services.{$provider}");
        $params = ['client_id' => $c['client_id'], 'redirect_uri' => $redirectUri, 'response_type' => 'code', 'state' => $state, 'nonce' => $nonce];

        if ($provider === 'google') {
            return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params + ['scope' => 'openid email profile', 'prompt' => 'select_account']);
        }

        return "https://login.microsoftonline.com/{$this->tenant()}/oauth2/v2.0/authorize?".http_build_query($params + ['scope' => 'openid email profile', 'response_mode' => 'query', 'prompt' => 'select_account']);
    }

    /**
     * Exchanges the authorisation code (server to server, with the client secret) and verifies the ID token that comes back.
     *
     * @return array{provider: string, sub: string, email: string, name: ?string}
     */
    public function fromAuthorizationCode(string $provider, string $code, string $redirectUri, ?string $nonce = null): array
    {
        $c = (array) config("services.{$provider}");
        $form = ['client_id' => $c['client_id'], 'client_secret' => $c['client_secret'], 'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redirectUri];
        $endpoint = $provider === 'google'
            ? 'https://oauth2.googleapis.com/token'
            : "https://login.microsoftonline.com/{$this->tenant()}/oauth2/v2.0/token";

        $token = Http::asForm()->timeout(10)->post($endpoint, $form)->throw()->json();
        $idToken = (string) ($token['id_token'] ?? '');
        if ($idToken === '') {
            throw new SocialSignInException('provider_error', 'The provider did not return an identity.');
        }

        return $this->fromIdToken($provider, $idToken, $nonce);
    }

    // --- an ID token (from the redirect flow, or sent by a native sign-in SDK) ---------------------------------------

    /** @return array{provider: string, sub: string, email: string, name: ?string} */
    public function fromIdToken(string $provider, string $idToken, ?string $nonce = null): array
    {
        if (! isset(self::PROVIDERS[$provider])) {
            throw new SocialSignInException('provider_unknown', 'Unknown sign-in provider.');
        }
        $audiences = $this->audiences($provider);
        if ($audiences === []) {
            throw new SocialSignInException('not_configured', 'That sign-in option is not available right now. Please use your email and password.');
        }

        try {
            $claims = Jwt::verify($idToken, fn (string $kid) => $this->keyFor($provider, $kid));
        } catch (Throwable $e) {
            throw new SocialSignInException('invalid_token', 'We could not verify that sign-in. Please try again.', $e);
        }

        if (! array_intersect($audiences, (array) ($claims['aud'] ?? []))) {
            throw new SocialSignInException('invalid_token', 'That sign-in was issued for a different application.');
        }
        if ($nonce !== null && ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new SocialSignInException('invalid_token', 'That sign-in link has expired. Please try again.');
        }

        $identity = $provider === 'google' ? $this->googleIdentity($claims) : $this->microsoftIdentity($claims);
        if (! filter_var($identity['email'], FILTER_VALIDATE_EMAIL) || ! filled($identity['sub'])) {
            throw new SocialSignInException('no_email', 'We could not confirm that account\'s email address. Please use your email and password.');
        }

        return $identity + ['provider' => $provider];
    }

    /** @return array{sub: string, email: string, name: ?string} */
    private function googleIdentity(array $claims): array
    {
        if (! in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new SocialSignInException('invalid_token', 'That sign-in did not come from Google.');
        }
        // Google says whether it verified the address; an unverified one proves nothing.
        if (! filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw new SocialSignInException('email_unverified', 'Google has not verified that email address.');
        }

        return ['sub' => (string) ($claims['sub'] ?? ''), 'email' => strtolower((string) ($claims['email'] ?? '')), 'name' => $claims['name'] ?? null];
    }

    /** @return array{sub: string, email: string, name: ?string} */
    private function microsoftIdentity(array $claims): array
    {
        // Accept only accounts from the directory we trust. In a multi-tenant sign-in anybody can create their own tenant with
        // any email address on it, so "common" / "organizations" are refused: set MICROSOFT_TENANT to your tenant id, or "consumers".
        $tenant = $this->tenant();
        $expectedTid = $tenant === 'consumers' ? self::MICROSOFT_CONSUMER_TENANT : $tenant;
        $tid = (string) ($claims['tid'] ?? '');
        if (in_array($tenant, ['common', 'organizations'], true) || $tid === '' || strcasecmp($tid, $expectedTid) !== 0) {
            throw new SocialSignInException('wrong_tenant', 'That Microsoft account is not from the directory this site accepts.');
        }
        if (strcasecmp((string) ($claims['iss'] ?? ''), "https://login.microsoftonline.com/{$tid}/v2.0") !== 0) {
            throw new SocialSignInException('invalid_token', 'That sign-in did not come from Microsoft.');
        }

        $email = $claims['email'] ?? $claims['preferred_username'] ?? null;

        return ['sub' => (string) ($claims['sub'] ?? ''), 'email' => strtolower((string) $email), 'name' => $claims['name'] ?? null];
    }

    // --- keys and configuration ----------------------------------------------------------------------------------

    /** The OAuth client ids whose tokens are accepted: the web client plus (optionally) the Android / iOS ones. */
    private function audiences(string $provider): array
    {
        $c = (array) config("services.{$provider}");

        return array_values(array_unique(array_filter([(string) ($c['client_id'] ?? ''), ...(array) ($c['extra_audiences'] ?? [])])));
    }

    private function tenant(): string
    {
        return (string) (config('services.microsoft.tenant') ?: 'consumers');
    }

    private function keyFor(string $provider, string $kid): ?string
    {
        // A key we do not know may simply be new: refresh once before giving up.
        return $this->keys($provider, false)[$kid] ?? $this->keys($provider, true)[$kid] ?? null;
    }

    /** @return array<string, string> key id => PEM */
    private function keys(string $provider, bool $refresh): array
    {
        $key = "social:jwks:{$provider}";
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addHours(6), function () use ($provider) {
            if ($provider === 'google') {
                // Google publishes these as certificates keyed by key id.
                return (array) Http::timeout(10)->get('https://www.googleapis.com/oauth2/v1/certs')->throw()->json();
            }

            $out = [];
            foreach ((array) Http::timeout(10)->get('https://login.microsoftonline.com/common/discovery/v2.0/keys')->throw()->json('keys') as $jwk) {
                if (isset($jwk['kid'], $jwk['n'], $jwk['e'])) {
                    $out[$jwk['kid']] = Jwt::pemFromJwk($jwk['n'], $jwk['e']);
                }
            }

            return $out;
        });
    }
}
