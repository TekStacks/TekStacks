<?php

namespace App\Services\Checks\Mail;

use Carbon\CarbonImmutable;

/**
 * The parts of a mail server's TLS certificate a mail check shows: who issued it, when it expires, the host names it
 * covers and whether it chains to an authority in the system trust store of the machine running the check, or null
 * when that machine has no trust store to check against.
 */
final class SmtpCertificate
{
    public readonly string $issuer;

    /** @var list<string> */
    public readonly array $names;

    /** @param  list<string>  $names */
    public function __construct(string $issuer, public readonly CarbonImmutable $expires, array $names, public readonly ?bool $trusted)
    {
        $this->issuer = mb_scrub($issuer, 'UTF-8');
        $this->names = array_map(fn (string $name) => mb_scrub($name, 'UTF-8'), array_values($names));
    }

    /**
     * Reads a certificate as openssl_x509_parse returns it. The names are its DNS subject alternative names, or its
     * common name when it has none.
     *
     * @param  array<string, mixed>  $x509
     */
    public static function fromX509(array $x509, ?bool $trusted): self
    {
        $names = [];
        foreach (explode(',', (string) ($x509['extensions']['subjectAltName'] ?? '')) as $entry) {
            if (str_starts_with($entry = trim($entry), 'DNS:')) {
                $names[] = substr($entry, 4);
            }
        }
        if ($names === [] && is_string($x509['subject']['CN'] ?? null)) {
            $names[] = $x509['subject']['CN'];
        }
        $issuer = array_filter([$x509['issuer']['CN'] ?? null, $x509['issuer']['O'] ?? null], 'is_string');

        return new self($issuer === [] ? 'unknown' : implode(', ', array_unique($issuer)),
            CarbonImmutable::createFromTimestampUTC((int) ($x509['validTo_time_t'] ?? 0)), $names, $trusted);
    }

    /** Whether one of the certificate's names covers $host. A wildcard covers exactly one leftmost label. */
    public function matches(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        foreach ($this->names as $name) {
            $name = strtolower(rtrim($name, '.'));
            if ($name === $host || (str_starts_with($name, '*.') && str_contains($host, '.') && substr($host, (int) strpos($host, '.')) === substr($name, 1))) {
                return true;
            }
        }

        return false;
    }
}
