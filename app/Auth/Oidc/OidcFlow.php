<?php

namespace App\Auth\Oidc;

use App\Models\OidcSettings;
use App\Models\User;
use App\Support\OutboundFailure;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class OidcFlow
{
    public const SESSION_KEY = 'oidc.flow';

    private const TTL_SECONDS = 600;

    private const LEEWAY_SECONDS = 60;

    public const SIGN_IN = 'signin';

    public const LINK = 'link';

    public function __construct(private readonly OidcDiscovery $discovery, private readonly Request $request, private readonly OidcDebug $debug) {}

    /**
     * @param  User|null  $linking  the signed in user a link is for; null for a sign in
     *
     * @throws OidcRefused
     */
    public function begin(string $purpose, ?User $linking = null): string
    {
        $settings = $this->settings();
        $document = $this->document($settings);
        $flow = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64),
            'purpose' => $purpose, 'user' => $linking?->getKey(), 'expires' => now()->getTimestamp() + self::TTL_SECONDS];
        $this->request->session()->put(self::SESSION_KEY, $flow);

        $endpoint = (string) $document['authorization_endpoint'];

        return $endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query([
            'response_type' => 'code',
            'client_id' => $settings->client_id,
            'redirect_uri' => self::redirectUri(),
            'scope' => 'openid email profile',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            ...$purpose === self::LINK ? ['prompt' => 'select_account'] : [],
        ]);
    }

    /**
     * @return array{purpose: string, user: int|null, claims: array<string, mixed>}
     *
     * @throws OidcRefused
     */
    public function finish(): array
    {
        $this->debug->begin();
        $flow = $this->request->session()->pull(self::SESSION_KEY);
        $state = $this->request->query('state');
        if (! is_array($flow) || ! is_string($state) || ! is_string($flow['state'] ?? null) || ! hash_equals($flow['state'], $state)) {
            throw new OidcRefused('That sign in was not started from this browser. Start again.', 'state');
        }
        if ((int) ($flow['expires'] ?? 0) < now()->getTimestamp()) {
            throw new OidcRefused('That sign in has expired. Start again.', 'state_expired');
        }
        $settings = $this->settings();
        $label = self::label($settings);
        if ($this->request->filled('error') || ! is_string($code = $this->request->query('code')) || $code === '') {
            throw new OidcRefused("{$label} did not sign you in. Try again, or ask your administrator.", 'provider_error');
        }

        $document = $this->document($settings);
        try {
            $response = $this->discovery->postForm((string) $document['token_endpoint'], [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::redirectUri(),
                'code_verifier' => (string) $flow['verifier'],
            ], $settings->client_id, (string) $settings->client_secret);
        } catch (OidcUnavailable) {
            throw new OidcRefused("TekStacks could not reach {$label}. Try again, or ask your administrator.", 'token_unreachable');
        }
        $idToken = $response->json('id_token');
        if ($response->successful() && ! is_string($idToken)) {
            Log::warning('OIDC token reply had no sign in token', ['host' => parse_url((string) $document['token_endpoint'], PHP_URL_HOST), 'status' => $response->status()]);
        }
        if (! $response->successful() || ! is_string($idToken)) {
            throw new OidcRefused("{$label} did not return a sign in token. Try again, or ask your administrator.", 'token_missing');
        }

        $claims = $this->verify($idToken, $settings, $document, (string) $flow['nonce']);
        $this->debug->checked($claims);

        return ['purpose' => (string) $flow['purpose'], 'user' => $flow['user'] ?? null, 'claims' => $claims];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     *
     * @throws OidcRefused
     */
    private function verify(string $idToken, OidcSettings $settings, array $document, string $nonce): array
    {
        $refuse = fn (string $reason) => new OidcRefused('Your sign in could not be checked. Try again, or ask your administrator.', $reason);
        $host = (string) parse_url($settings->issuer_url, PHP_URL_HOST);
        $reject = function (string $reason) use ($refuse, $host) {
            Log::warning('OIDC sign in token refused', ['host' => $host, 'reason' => $reason]);

            return $refuse($reason);
        };

        $jwksUri = (string) $document['jwks_uri'];
        try {
            $reply = $this->discovery->get($jwksUri);
        } catch (OidcUnavailable) {
            throw $refuse('keys_unreachable');
        }
        try {
            $keys = JWK::parseKeySet(self::rsaKeys($reply->json()), 'RS256');
        } catch (Throwable $e) {
            if ($reply->successful()) {
                OutboundFailure::log('OIDC signing keys refused', $reply, ['host' => (string) parse_url($jwksUri, PHP_URL_HOST), 'reason' => $e->getMessage()]);
            }

            throw $refuse('token_invalid');
        }
        try {
            JWT::$leeway = self::LEEWAY_SECONDS;
            $claims = (array) JWT::decode($idToken, $keys);
        } catch (SignatureInvalidException) {
            throw $reject('signature');
        } catch (ExpiredException) {
            throw $reject('expired');
        } catch (BeforeValidException) {
            throw $reject('not_yet_valid');
        } catch (Throwable) {
            throw $reject('token_invalid');
        }

        $audiences = is_array($claims['aud'] ?? null) ? $claims['aud'] : [$claims['aud'] ?? null];
        $checks = [
            'issuer' => ($claims['iss'] ?? null) === $settings->issuer_url,
            'audience' => in_array($settings->client_id, $audiences, true)
                && (count($audiences) === 1 || ($claims['azp'] ?? null) === $settings->client_id),
            'nonce' => is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce']),
            'subject' => is_string($claims['sub'] ?? null) && $claims['sub'] !== '' && strlen($claims['sub']) <= 255,
        ];
        foreach ($checks as $reason => $passed) {
            if (! $passed) {
                throw $reject($reason);
            }
        }

        return $claims;
    }

    /**
     * A shared secret, or a public key marked for a shared secret algorithm, would let anyone who reads the key set sign tokens.
     *
     * @return array{keys: list<array<string, mixed>>}
     */
    private static function rsaKeys(mixed $set): array
    {
        $keys = is_array($set) && is_array($set['keys'] ?? null) ? $set['keys'] : [];

        return ['keys' => array_values(array_filter($keys, fn ($key) => is_array($key)
            && ($key['kty'] ?? null) === 'RSA'
            && (! isset($key['alg']) || str_starts_with((string) $key['alg'], 'RS'))))];
    }

    /** @throws OidcRefused */
    private function settings(): OidcSettings
    {
        return (OidcProvider::onThisInstall() ? OidcSettings::current() : null) ?? throw new OidcRefused('Signing in with an OIDC provider is not set up for this company.', 'not_configured');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws OidcRefused
     */
    private function document(OidcSettings $settings): array
    {
        try {
            return $this->discovery->document($settings->issuer_url);
        } catch (OidcUnavailable) {
            throw new OidcRefused('TekStacks could not reach '.self::label($settings).'. Try again, or ask your administrator.', 'discovery');
        }
    }

    public static function label(OidcSettings $settings): string
    {
        return $settings->display_name ?? (string) parse_url($settings->issuer_url, PHP_URL_HOST);
    }

    public static function redirectUri(): string
    {
        return route('login.oidc.callback');
    }
}
