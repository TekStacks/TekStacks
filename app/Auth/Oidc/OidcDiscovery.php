<?php

namespace App\Auth\Oidc;

use App\Files\HostResolver;
use App\Files\RemoteImage;
use App\Support\OutboundFailure;
use App\Tenancy\SingleTenantResolver;
use App\Tenancy\TenantResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

class OidcDiscovery
{
    public const MAX_BYTES = 100 * 1024;

    public const ENDPOINTS = ['authorization_endpoint', 'token_endpoint', 'jwks_uri'];

    public function __construct(private readonly HostResolver $resolver) {}

    public function check(string $issuer): DiscoveryResult
    {
        try {
            $document = $this->document($issuer);
        } catch (OidcUnavailable $e) {
            return new DiscoveryResult(false, $e->getMessage());
        }
        $issuer = trim($issuer);

        return new DiscoveryResult(true, "Found {$issuer}. Sign in at {$document['authorization_endpoint']}, tokens from {$document['token_endpoint']}, keys from {$document['jwks_uri']}.");
    }

    /**
     * @return array<string, mixed>
     *
     * @throws OidcUnavailable
     */
    public function document(string $issuer): array
    {
        $issuer = trim($issuer);
        $parts = parse_url($issuer);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new OidcUnavailable('The issuer is not a web address.');
        }
        if (strtolower($parts['scheme']) !== 'https') {
            throw new OidcUnavailable('The issuer must be an https address.');
        }

        $response = $this->get(rtrim($issuer, '/').'/.well-known/openid-configuration');
        try {
            if ($response->redirect()) {
                throw self::notAnIssuer('its discovery address redirects to another address');
            }
            if (! $response->successful()) {
                throw self::notAnIssuer('its discovery address answered '.$response->status());
            }
            $document = json_decode($response->body(), true);
            if (! is_array($document)) {
                throw self::notAnIssuer('its discovery address answered with something that is not JSON');
            }
            if (! is_string($document['issuer'] ?? null) || $document['issuer'] === '') {
                throw self::notAnIssuer('its discovery document names no issuer');
            }
            if ($document['issuer'] !== $issuer) {
                $named = mb_substr(preg_replace('/[^\P{C}]/u', '', $document['issuer']) ?? '', 0, 255);

                throw new OidcUnavailable("The address entered is not an OIDC issuer as written: its discovery document names the issuer {$named}. Enter that as the issuer URL.");
            }

            $missing = array_values(array_filter(self::ENDPOINTS, fn (string $key) => ! self::isEndpoint($document[$key] ?? null)));
            if ($missing !== []) {
                throw new OidcUnavailable('The discovery document is missing '.implode(', ', $missing).'.');
            }
        } catch (OidcUnavailable $e) {
            if ($response->successful()) {
                OutboundFailure::log('OIDC discovery refused', $response, ['host' => (string) $parts['host'], 'reason' => $e->getMessage()]);
            }

            throw $e;
        }

        return $document;
    }

    /** @throws OidcUnavailable */
    public function get(string $url): Response
    {
        return $this->send($url, fn (PendingRequest $request) => $request->acceptJson()->get($url));
    }

    /**
     * @param  array<string, string>  $form
     *
     * @throws OidcUnavailable
     */
    public function postForm(string $url, array $form, string $username, string $password): Response
    {
        return $this->send($url, fn (PendingRequest $request) => $request->acceptJson()->asForm()
            ->withBasicAuth(rawurlencode($username), rawurlencode($password))->post($url, $form), [$password]);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @param  list<string>  $secrets  credentials the request carries, kept out of the log
     *
     * @throws OidcUnavailable
     */
    private function send(string $url, callable $call, array $secrets = []): Response
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https') {
            throw new OidcUnavailable('The issuer must be an https address.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);

        $curl = [];
        if (! (app(TenantResolver::class) instanceof SingleTenantResolver)) {
            if ($port !== 443) {
                throw new OidcUnavailable('Only the standard https port is read.');
            }
            $addresses = $this->resolver->addresses($host);
            if ($addresses === []) {
                throw self::unreachable($host);
            }
            foreach ($addresses as $address) {
                if (! RemoteImage::isPublic($address)) {
                    throw new OidcUnavailable('That address is not on the public internet.');
                }
            }
            // Pinned to the address checked above, so a second DNS answer cannot point the request at a private one.
            $curl = [CURLOPT_RESOLVE => [$host.':443:'.(str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0])]];
        }

        $tooLarge = false;
        $cap = function () use (&$tooLarge) {
            $tooLarge = true;
            throw new RuntimeException('Too large.');
        };
        try {
            $response = $call(Http::withOptions([
                'allow_redirects' => false,
                'curl' => $curl,
                'on_headers' => fn (ResponseInterface $headers) => (int) $headers->getHeaderLine('Content-Length') > self::MAX_BYTES ? $cap() : null,
                'progress' => fn ($total, $downloaded) => $downloaded > self::MAX_BYTES ? $cap() : null,
            ])->connectTimeout(3)->timeout(5)->withUserAgent('TekStacks OIDC'));
        } catch (Throwable $e) {
            if ($tooLarge) {
                throw self::tooLarge($host, $parts);
            }
            OutboundFailure::log('OIDC request failed', $e, ['host' => $host, 'path' => (string) ($parts['path'] ?? '/')], $secrets);

            throw self::unreachable($host);
        }

        if (strlen($response->body()) > self::MAX_BYTES) {
            throw self::tooLarge($host, $parts);
        }
        if (! $response->successful()) {
            OutboundFailure::log('OIDC request failed', $response, ['host' => $host, 'path' => (string) ($parts['path'] ?? '/')], $secrets);
        }

        return $response;
    }

    private static function isEndpoint(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 2048 && str_starts_with(strtolower($value), 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private static function unreachable(string $host): OidcUnavailable
    {
        return new OidcUnavailable("TekStacks could not reach {$host}: it did not answer in time, or its certificate is not trusted.");
    }

    private static function notAnIssuer(string $reason): OidcUnavailable
    {
        return new OidcUnavailable("The address entered is not an OIDC issuer: {$reason}.");
    }

    /**
     * Logs the oversized reply and returns the refusal to throw.
     *
     * @param  array<string, mixed>  $parts  the request address, as parse_url gives it
     */
    private static function tooLarge(string $host, array $parts): OidcUnavailable
    {
        Log::warning('OIDC request failed', ['host' => $host, 'path' => (string) ($parts['path'] ?? '/'), 'error' => 'The reply is larger than '.(self::MAX_BYTES / 1024).' KB.']);

        return new OidcUnavailable('The discovery document is too large (over '.(self::MAX_BYTES / 1024).' KB).');
    }
}
