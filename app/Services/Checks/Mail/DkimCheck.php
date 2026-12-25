<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;

/** Checks the DKIM key a domain publishes for one selector: that it is there, its type and length, and whether it is in test mode. */
class DkimCheck
{
    /** RSA keys shorter than this are weak. */
    private const MIN_RSA_BITS = 2048;

    private const LABEL = '/^[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?$/';

    public function __construct(private readonly MailDns $dns) {}

    /** The selector a person typed, lowercase; null when it cannot be one. */
    public static function selector(string $typed): ?string
    {
        $value = strtolower(trim($typed));
        if ($value === '' || strlen($value) > 120) {
            return null;
        }
        foreach (explode('.', $value) as $label) {
            if (! preg_match(self::LABEL, $label)) {
                return null;
            }
        }

        return $value;
    }

    /** @return list<array<string, mixed>> */
    public function checks(string $domain, ?string $selector): array
    {
        if ($selector === null) {
            return [MailReport::check('info', 'DKIM key', 'Give a selector, the s= tag of a DKIM-Signature header, to check its key.')];
        }

        $name = "{$selector}._domainkey.{$domain}";
        try {
            $texts = $this->dns->texts($name);
        } catch (CheckFailed $e) {
            return [MailReport::failed('DKIM key', $e, $domain)];
        }

        $records = array_values(array_filter($texts, fn (string $text) => preg_match('/(^|;)\s*p=/i', $text) === 1));
        if ($records === []) {
            return [MailReport::check('fail', 'DKIM key', "No DKIM key is published at {$name}.")];
        }

        $record = $records[0];
        $tags = MailReport::tags($record);
        $key = (string) preg_replace('/\s+/', '', $tags['p'] ?? '');
        if ($key === '') {
            return [MailReport::check('fail', 'DKIM key', "{$name} has an empty key: it is revoked.", [$record])];
        }

        $type = strtolower($tags['k'] ?? 'rsa');
        $bits = self::bits($type, $key);
        $checks = [match (true) {
            $bits === null => MailReport::check('fail', 'DKIM key', "{$name} publishes a key of type {$type} that cannot be read.", [$record]),
            $type === 'rsa' && $bits < self::MIN_RSA_BITS => MailReport::check('warn', 'DKIM key', "{$name} publishes a {$bits} bit RSA key. Keys under ".self::MIN_RSA_BITS.' bits are weak.', [$record]),
            default => MailReport::check('pass', 'DKIM key', "{$name} publishes a {$bits} bit ".($type === 'rsa' ? 'RSA' : 'Ed25519').' key.', [$record]),
        }];

        $flags = array_map('trim', explode(':', strtolower($tags['t'] ?? '')));
        $checks[] = in_array('y', $flags, true)
            ? MailReport::check('warn', 'DKIM test mode', 't=y: the domain is testing DKIM, and receivers treat its signed mail no differently from unsigned mail.')
            : MailReport::check('pass', 'DKIM test mode', 'The key is not in test mode.');

        return $checks;
    }

    /** The length of a published key in bits; null when it cannot be read as the type it claims. */
    private static function bits(string $type, string $key): ?int
    {
        $der = base64_decode($key, true);
        if ($der === false) {
            return null;
        }
        if ($type === 'ed25519') {
            return strlen($der) === 32 ? 256 : null;
        }
        if ($type !== 'rsa') {
            return null;
        }

        $public = @openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n");
        $details = $public === false ? false : openssl_pkey_get_details($public);

        return $details !== false && $details['type'] === OPENSSL_KEYTYPE_RSA ? (int) $details['bits'] : null;
    }
}
