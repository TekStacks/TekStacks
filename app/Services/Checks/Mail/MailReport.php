<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;
use App\Services\Checks\Registry\PublicHost;
use App\Services\Checks\Registry\RefusedHost;
use App\Support\PublicAddress;

/**
 * A mail check for one domain: its mail servers with their certificates, and the SPF, DMARC and DKIM records it
 * publishes, each check marked pass, warn, fail or info with what it found. A mail server is connected to only at an
 * address checked to be public, and one with any private or reserved address is reported and never dialed. A source
 * that does not answer is logged and marked on the check that asked it, and the rest of the report is still shown.
 */
class MailReport
{
    /** The most mail servers one check connects to, lowest preference number first. */
    public const MAX_HOSTS = 5;

    private const HOST = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    public function __construct(
        private readonly MailDns $dns,
        private readonly SpfCheck $spf,
        private readonly DmarcCheck $dmarc,
        private readonly DkimCheck $dkim,
        private readonly SmtpCheck $smtp,
        private readonly PublicHost $hosts,
    ) {}

    /** @return array{domain: string, tally: array{pass: int, warn: int, fail: int}, sections: list<array{title: string, checks: list<array<string, mixed>>}>} */
    public function build(string $domain, ?string $selector = null): array
    {
        $sections = [
            ['title' => 'Mail servers', 'checks' => $this->servers($domain)],
            ['title' => 'SPF', 'checks' => $this->spf->checks($domain)],
            ['title' => 'DMARC', 'checks' => $this->dmarc->checks($domain)],
            ['title' => 'DKIM', 'checks' => $this->dkim->checks($domain, $selector)],
        ];

        $tally = ['pass' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($sections as $section) {
            foreach ($section['checks'] as $check) {
                if (isset($tally[$check['status']])) {
                    $tally[$check['status']]++;
                }
            }
        }

        return ['domain' => $domain, 'tally' => $tally, 'sections' => $sections];
    }

    /**
     * Whether a source of a built check did not answer.
     *
     * @param  array{sections: list<array{checks: list<array<string, mixed>>}>}  $found
     */
    public static function incomplete(array $found): bool
    {
        foreach ($found['sections'] as $section) {
            foreach ($section['checks'] as $check) {
                if (! empty($check['unanswered'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Rules a saved check meets, so it is drawn the same as a fresh one. Unknown keys are left out of what passes.
     *
     * @return array<string, string>
     */
    public static function savedRules(string $prefix): array
    {
        $rules = [
            '' => 'required|array', 'domain' => 'required|string',
            'tally' => 'required|array', 'tally.pass' => 'required|integer', 'tally.warn' => 'required|integer', 'tally.fail' => 'required|integer',
            'sections' => 'present|array', 'sections.*.title' => 'required|string', 'sections.*.checks' => 'present|array',
            'sections.*.checks.*.status' => 'required|in:pass,warn,fail,info', 'sections.*.checks.*.title' => 'required|string',
            'sections.*.checks.*.detail' => 'present|string', 'sections.*.checks.*.values' => 'present|array', 'sections.*.checks.*.values.*' => 'string',
            'sections.*.checks.*.unanswered' => 'boolean',
        ];

        return array_combine(array_map(fn (string $key) => $key === '' ? $prefix : "{$prefix}.{$key}", array_keys($rules)), $rules);
    }

    /**
     * One check: its status (pass, warn, fail or info), a title, what it found in words and the values it read.
     *
     * @param  list<string>  $values
     * @return array{status: string, title: string, detail: string, values: list<string>}
     */
    public static function check(string $status, string $title, string $detail, array $values = []): array
    {
        return ['status' => $status, 'title' => $title, 'detail' => $detail, 'values' => array_values($values)];
    }

    /**
     * A check whose source did not answer, logged with its cause and marked unanswered.
     *
     * @return array{status: string, title: string, detail: string, values: list<string>, unanswered: true}
     */
    public static function failed(string $title, CheckFailed $e, string $domain): array
    {
        CheckService::log('Mail check failed', $e, ['asked' => $domain, 'check' => $title]);

        return self::check('fail', $title, $e->getMessage()) + ['unanswered' => true];
    }

    /** @return array<string, string> a record's tags, keyed by lowercase name */
    public static function tags(string $record): array
    {
        $tags = [];
        foreach (explode(';', $record) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
            if ($value !== null) {
                $tags[strtolower(trim($name))] = trim($value);
            }
        }

        return $tags;
    }

    /**
     * Why a mail server the guard refused is not connected to: its name is not a host name, its address lookup got no
     * answer, it has no address, every address is private or reserved, one is private or reserved beside public ones,
     * every address is public IPv6, or this lookup finds a public IPv4 address the guard's own lookup did not.
     *
     * @return array<string, mixed>
     */
    private function refused(string $host, string $domain): array
    {
        $title = "SMTP on {$host}";
        if (strlen($host) > 253 || ! preg_match(self::HOST, $host)) {
            return self::check('warn', $title, "{$host} is not a valid host name, so it is not tested.");
        }
        try {
            $addresses = $this->dns->addresses($host);
        } catch (CheckFailed $e) {
            return self::failed($title, $e, $domain);
        }

        $private = array_values(array_filter($addresses, fn (string $ip) => ! PublicAddress::isPublicIp($ip)));

        return match (true) {
            $addresses === [] => self::check('fail', $title, "{$host} has no address, so mail for it cannot be delivered there."),
            count($private) === count($addresses) => self::check('fail', $title, "{$host} has no public address, so it is not connected to. Senders on the internet cannot deliver mail to it.", $addresses),
            $private !== [] => self::check('warn', $title, "{$host} has a private or reserved address (".implode(', ', $private).') beside its public ones, so it is not tested. Senders that pick that address cannot deliver there.', $addresses),
            array_filter($addresses, fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) !== [] => self::check('info', $title,
                "TekStacks could not confirm {$host}'s addresses before connecting, so it is not tested. Check again in a moment.", $addresses) + ['unanswered' => true],
            default => self::check('info', $title, "{$host} has only IPv6 addresses, and this check connects over IPv4 only, so it is not tested.", $addresses),
        };
    }

    /** @return list<array<string, mixed>> */
    private function servers(string $domain): array
    {
        try {
            $records = $this->dns->mx($domain);
        } catch (CheckFailed $e) {
            return [self::failed('MX records', $e, $domain)];
        }
        usort($records, fn (array $a, array $b) => [$a['preference'], $a['host']] <=> [$b['preference'], $b['host']]);

        if (count($records) === 1 && $records[0]['host'] === '') {
            return [self::check('info', 'MX records', "{$domain} publishes a null MX: it accepts no mail.")];
        }
        if ($records === []) {
            return [self::check('fail', 'MX records', "{$domain} has no MX records, so it cannot reliably receive mail.")];
        }

        $count = count($records);
        $checks = [self::check('pass', 'MX records', "{$domain} lists {$count} mail ".($count === 1 ? 'server' : 'servers').', tried in order of preference, lowest number first.',
            array_map(fn (array $record) => "{$record['preference']} {$record['host']}", $records))];
        if ($count > self::MAX_HOSTS) {
            $checks[] = self::check('info', 'Mail servers tested', 'The first '.self::MAX_HOSTS.' mail servers are tested.');
        }

        [$rows, $targets] = [[], []];
        foreach (array_slice($records, 0, self::MAX_HOSTS) as $index => $record) {
            if (filter_var($record['host'], FILTER_VALIDATE_IP) !== false) {
                $rows[$index] = [self::check('fail', "SMTP on {$record['host']}",
                    "{$record['host']} is an address, and an MX record must name a host, not an address, so it is not connected to.")];

                continue;
            }
            try {
                $targets[$index] = ['host' => $record['host'], 'address' => $this->hosts->address($record['host'])];
            } catch (RefusedHost) {
                $rows[$index] = [$this->refused($record['host'], $domain)];
            }
        }
        $rows = $this->smtp->checkAll($targets, $domain) + $rows;
        ksort($rows);

        return array_merge($checks, ...array_values($rows));
    }
}
