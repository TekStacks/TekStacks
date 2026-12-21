<?php

namespace App\Install;

/** @api */
enum TlsMode: string
{
    case LetsEncrypt = 'letsencrypt';
    case Internal = 'internal';
    case Certificate = 'certificate';

    /** A reverse proxy in front terminates HTTPS and forwards plain HTTP. */
    case Proxy = 'proxy';

    /** The supplied certificate and its key, relative to the Docker data root. */
    public const CERTIFICATE_FILE = 'caddy/certificate.pem';

    public const KEY_FILE = 'caddy/key.pem';

    /** Suffixes no public certificate authority issues for. */
    private const PRIVATE_SUFFIXES = ['.lan', '.local', '.test'];

    public static function forHost(string $host): self
    {
        return self::isPublic($host) ? self::LetsEncrypt : self::Internal;
    }

    /** Let's Encrypt cannot issue for a private host; the other modes take any. */
    public function allows(string $host): bool
    {
        return $this !== self::LetsEncrypt || self::isPublic($host);
    }

    public function label(): string
    {
        return match ($this) {
            self::LetsEncrypt => 'Let\'s Encrypt',
            self::Internal => 'A private certificate authority',
            self::Certificate => 'Your own certificate',
            self::Proxy => 'None (behind a proxy)',
        };
    }

    private static function isPublic(string $host): bool
    {
        $host = strtolower(rtrim(trim($host, '[]'), '.'));

        if (filter_var($host, FILTER_VALIDATE_IP) !== false || ! str_contains($host, '.')) {
            return false;
        }

        foreach (self::PRIVATE_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        return true;
    }
}
