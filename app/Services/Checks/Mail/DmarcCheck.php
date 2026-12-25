<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;

/**
 * Reads a domain's DMARC record and explains each tag: the policy, the subdomain policy, alignment, the percentage it
 * applies to and where reports go. A subdomain without a record of its own is told the record of its nearest parent
 * domain that publishes one, and the policy that record gives subdomains.
 */
class DmarcCheck
{
    private const POLICIES = [
        'none' => 'receivers take no action on mail that fails DMARC, and only report it',
        'quarantine' => 'receivers send mail that fails DMARC to spam',
        'reject' => 'receivers refuse mail that fails DMARC',
    ];

    private const SUBDOMAIN_POLICIES = [
        'none' => 'receivers take no action on mail from subdomains that fails DMARC',
        'quarantine' => 'receivers send mail from subdomains that fails DMARC to spam',
        'reject' => 'receivers refuse mail from subdomains that fails DMARC',
    ];

    public function __construct(private readonly MailDns $dns) {}

    /** @return list<array<string, mixed>> */
    public function checks(string $domain): array
    {
        $name = "_dmarc.{$domain}";
        try {
            $records = $this->dns->tagged($name, 'v=DMARC1');
        } catch (CheckFailed $e) {
            return [MailReport::failed('One DMARC record', $e, $domain)];
        }

        if ($records === []) {
            return [$this->parent($domain) ?? MailReport::check('fail', 'One DMARC record', "{$domain} publishes no DMARC record at {$name}"
                .(substr_count($domain, '.') > 1 ? ', and neither do its parent domains' : '').', so receivers apply no policy to mail that fails SPF and DKIM.')];
        }
        if (count($records) > 1) {
            return [MailReport::check('fail', 'One DMARC record', "{$domain} publishes ".count($records).' DMARC records, so receivers ignore them all.', $records)];
        }

        $tags = MailReport::tags($records[0]);
        $policy = strtolower($tags['p'] ?? '');
        $checks = [MailReport::check('pass', 'One DMARC record', "{$domain} publishes one DMARC record.", [$records[0]])];

        if (! isset(self::POLICIES[$policy])) {
            $checks[] = MailReport::check('fail', 'DMARC policy', 'The record has no valid p tag, so receivers ignore it.');

            return $checks;
        }
        $checks[] = MailReport::check($policy === 'none' ? 'warn' : 'pass', 'DMARC policy', "p={$policy}: ".self::POLICIES[$policy].'.');

        $subdomain = strtolower($tags['sp'] ?? '');
        $checks[] = match (true) {
            isset(self::SUBDOMAIN_POLICIES[$subdomain]) => MailReport::check('info', 'Subdomain policy', "sp={$subdomain}: ".self::SUBDOMAIN_POLICIES[$subdomain].'.'),
            isset($tags['sp']) => MailReport::check('info', 'Subdomain policy', "sp={$tags['sp']} is not a policy, so subdomains follow p={$policy}."),
            default => MailReport::check('info', 'Subdomain policy', "No sp, so subdomains follow p={$policy}."),
        };
        $checks[] = MailReport::check('info', 'Alignment', self::alignment('adkim', 'the DKIM signing domain', $tags).' '.self::alignment('aspf', 'the SPF domain', $tags));
        $checks[] = self::percentage($tags, $policy);
        $checks[] = self::reports($tags);

        return $checks;
    }

    /**
     * The check for a subdomain without a record of its own: the record of the nearest parent domain that publishes
     * one and the policy it gives subdomains, or a parent lookup that got no answer; null when no parent domain
     * publishes one.
     *
     * @return array<string, mixed>|null
     */
    private function parent(string $domain): ?array
    {
        $labels = explode('.', $domain);
        for ($i = 1; count($labels) - $i >= 2; $i++) {
            $parent = implode('.', array_slice($labels, $i));
            try {
                $records = $this->dns->tagged("_dmarc.{$parent}", 'v=DMARC1');
            } catch (CheckFailed $e) {
                return MailReport::failed('DMARC policy', $e, $domain);
            }
            if ($records === []) {
                continue;
            }

            $follows = "{$domain} publishes no DMARC record of its own, so it follows its parent domain's record at _dmarc.{$parent}";
            if (count($records) > 1) {
                return MailReport::check('fail', 'DMARC policy', "{$follows}, but {$parent} publishes ".count($records).', so receivers ignore them all.', $records);
            }
            $tags = MailReport::tags($records[0]);
            if (! isset(self::SUBDOMAIN_POLICIES[strtolower($tags['p'] ?? '')])) {
                return MailReport::check('fail', 'DMARC policy', "{$follows}, which has no valid p tag, so receivers ignore it.", $records);
            }
            $tag = isset(self::SUBDOMAIN_POLICIES[strtolower($tags['sp'] ?? '')]) ? 'sp' : 'p';
            $policy = strtolower($tags[$tag]);

            return MailReport::check($policy === 'none' ? 'warn' : 'pass', 'DMARC policy', "{$follows}: {$tag}={$policy}, ".self::SUBDOMAIN_POLICIES[$policy].'.', $records);
        }

        return null;
    }

    /** @param  array<string, string>  $tags */
    private static function alignment(string $tag, string $what, array $tags): string
    {
        $mode = strtolower($tags[$tag] ?? '');

        return $mode === 's'
            ? "{$tag}=s: {$what} must match the From domain exactly."
            : "{$tag}=r".($mode === 'r' ? '' : ' (the default)').": {$what} need only share the From domain's organizational domain.";
    }

    /**
     * @param  array<string, string>  $tags
     * @param  string  $policy  the record's p tag, lowercase
     * @return array<string, mixed>
     */
    private static function percentage(array $tags, string $policy): array
    {
        if (isset($tags['pct']) && $policy === 'none') {
            return MailReport::check('info', 'Percentage', "pct={$tags['pct']} changes nothing while p=none.");
        }
        if (! isset($tags['pct'])) {
            return MailReport::check('pass', 'Percentage', 'pct=100 (the default): the policy applies to all failing mail.');
        }
        $pct = $tags['pct'];
        if (! ctype_digit($pct) || (int) $pct > 100) {
            return MailReport::check('warn', 'Percentage', "pct={$pct} is not a number from 0 to 100, so receivers apply the policy to all failing mail.");
        }

        return (int) $pct === 100
            ? MailReport::check('pass', 'Percentage', 'pct=100: the policy applies to all failing mail.')
            : MailReport::check('warn', 'Percentage', "pct={$pct}: the policy applies to {$pct}% of failing mail, and the rest gets the next weaker policy.");
    }

    /**
     * @param  array<string, string>  $tags
     * @return array<string, mixed>
     */
    private static function reports(array $tags): array
    {
        $lines = [
            isset($tags['rua']) ? "rua: aggregate reports go to {$tags['rua']}." : 'No rua, so nobody receives aggregate reports.',
            isset($tags['ruf']) ? "ruf: failure reports go to {$tags['ruf']}." : 'No ruf, so no failure reports are asked for.',
        ];

        return MailReport::check(isset($tags['rua']) ? 'pass' : 'warn', 'Reports', implode(' ', $lines));
    }
}
