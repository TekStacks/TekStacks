<?php

namespace App\Http;

use App\Install\InstallWindow;
use App\Install\TlsMode;
use Illuminate\Http\Request;

/**
 * The only addresses whose X-Forwarded-For is believed: Cloudflare, which sits in front of every
 * TekStacks host, and private networks (the dev proxy, the container network). A self-hosted install
 * behind its own proxy trusts the proxies it names, or else private networks alone. Anyone else who
 * reaches the server directly is logged and rate limited by their own address, so a forged header
 * cannot fake an IP in the activity log or slip past a sign in throttle. Until the installer saves an HTTPS mode, the
 * same proxies may say who the visitor is and that it came over https, so the installer works through a proxy.
 *
 * Cloudflare's ranges are published at https://www.cloudflare.com/ips/.
 */
final class TrustedProxies
{
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public const PRIVATE = ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];

    /**
     * Production trusts Cloudflare alone: Apache answers Cloudflare directly there, and on a shared server another
     * account could reach Apache from localhost with a made up address. Elsewhere the local proxy is private too.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        if (self::behindProxy() || self::awaitingMode()) {
            return self::named() ?: self::PRIVATE;
        }

        return app()->isProduction() ? self::CLOUDFLARE : [...self::CLOUDFLARE, ...self::PRIVATE];
    }

    /** Only the visitor's address and https are believed; a forwarded host, port or prefix never is. */
    public const HEADERS = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    /** Behind a proxy the forwarded host is believed too, since the proxy may not pass the visitor's Host on. */
    public const PROXY_HEADERS = self::HEADERS | Request::HEADER_X_FORWARDED_HOST;

    /** The forwarded headers believed from the addresses all() returns. */
    public static function headers(): int
    {
        return self::behindProxy() ? self::PROXY_HEADERS : self::HEADERS;
    }

    /**
     * The proxy addresses or ranges a self-hosted install names in TEKSTACKS_TRUSTED_PROXIES, comma separated.
     *
     * @return list<string>
     */
    private static function named(): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) config('install.trusted_proxies')))));
    }

    /**
     * Whether a self-hosted install runs behind a reverse proxy that terminates HTTPS. That proxy reaches the app from
     * the loopback or a private network, and nothing else is trusted then.
     */
    private static function behindProxy(): bool
    {
        return config('install.tls') === TlsMode::Proxy->value;
    }

    /** Whether the installer answers this request and has not saved an HTTPS mode yet. */
    private static function awaitingMode(): bool
    {
        return blank(config('install.tls')) && app(InstallWindow::class)->open();
    }
}
