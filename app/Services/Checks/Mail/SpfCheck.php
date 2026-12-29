<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;

/**
 * Checks a domain's SPF record: that there is exactly one, that every term parses, that evaluating it needs no more
 * than 10 DNS lookups, and what its all qualifier tells receivers.
 */
class SpfCheck
{
    /** The most DNS lookups an SPF evaluation may make before it permanently fails. */
    public const LOOKUP_LIMIT = 10;

    /** The terms that cost a DNS lookup when evaluated. */
    private const LOOKUP_TERMS = ['include', 'a', 'mx', 'ptr', 'exists', 'redirect'];

    public function __construct(private readonly MailDns $dns) {}

    /** @return list<array<string, mixed>> */
    public function checks(string $domain): array
    {
        try {
            $records = $this->dns->tagged($domain, 'v=spf1');
        } catch (CheckFailed $e) {
            return [MailReport::failed('One SPF record', $e, $domain)];
        }

        if ($records === []) {
            return [MailReport::check('fail', 'One SPF record', "{$domain} publishes no SPF record, so receivers cannot tell which servers may send its mail.")];
        }
        if (count($records) > 1) {
            return [MailReport::check('fail', 'One SPF record', "{$domain} publishes ".count($records).' SPF records. SPF permanently fails when there is more than one.', $records)];
        }

        $record = $records[0];
        $terms = self::terms($record);
        $checks = [MailReport::check('pass', 'One SPF record', "{$domain} publishes one SPF record.", [$record])];

        $unreadable = array_values(array_filter($terms, fn (string $term) => ! self::readable($term)));
        $checks[] = $unreadable === []
            ? MailReport::check('pass', 'SPF syntax', 'Every term in the record parses.')
            : MailReport::check('fail', 'SPF syntax', 'SPF cannot read '.count($unreadable).' '.(count($unreadable) === 1 ? 'term' : 'terms').', and a receiver that cannot parse the record treats it as a permanent error.', $unreadable);

        [$asked, $broken, $unanswered, $macros] = [[], [], [], false];
        $lookups = $this->lookups($terms, $asked, $broken, $unanswered, $macros);
        foreach ($unanswered as $e) {
            CheckService::log('Mail check failed', $e, ['asked' => $domain, 'check' => 'SPF lookups']);
        }
        $checks[] = match (true) {
            $lookups > self::LOOKUP_LIMIT => MailReport::check('fail', 'SPF lookups', "Evaluating the record takes at least {$lookups} DNS lookups, over the limit of ".self::LOOKUP_LIMIT.', so receivers treat it as a permanent error.'),
            $broken !== [] => MailReport::check('fail', 'SPF lookups', implode(', and ', $broken).', so receivers treat the record as a permanent error.'),
            $unanswered !== [] => MailReport::check('warn', 'SPF lookups', implode(' ', array_map(fn (CheckFailed $e) => rtrim($e->getMessage(), '.').', so the lookup count is incomplete.', $unanswered))),
            $macros => MailReport::check('pass', 'SPF lookups', "The record makes at least {$lookups} of the ".self::LOOKUP_LIMIT.' DNS lookups SPF allows. A target with a macro is counted once and not followed, since what it names depends on the sender.'),
            default => MailReport::check('pass', 'SPF lookups', "The record makes {$lookups} of the ".self::LOOKUP_LIMIT.' DNS lookups SPF allows.'),
        } + ($unanswered !== [] ? ['unanswered' => true] : []);

        $checks[] = $this->allCheck($terms);

        return $checks;
    }

    /** @return list<string> the terms after v=spf1 */
    private static function terms(string $record): array
    {
        return array_slice(preg_split('/\s+/', trim($record), flags: PREG_SPLIT_NO_EMPTY), 1);
    }

    /** Whether a term is a mechanism or modifier SPF can parse. */
    private static function readable(string $term): bool
    {
        $mechanism = (string) preg_replace('/^[+?~-]/', '', $term);

        if (preg_match('/^(all|ptr(:\S+)?|include:\S+|exists:\S+|(a|mx)(:[^\/\s]+)?(\/\d{1,2})?(\/\/\d{1,3})?)$/i', $mechanism)) {
            return true;
        }
        if (preg_match('/^ip4:([^\/]+)(\/(\d{1,2}))?$/i', $mechanism, $match)) {
            return filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && (int) ($match[3] ?? 32) <= 32;
        }
        if (preg_match('/^ip6:([^\/]+)(\/(\d{1,3}))?$/i', $mechanism, $match)) {
            return filter_var($match[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && (int) ($match[3] ?? 128) <= 128;
        }

        return $term === $mechanism && preg_match('/^[a-z][a-z0-9_.-]*=\S*$/i', $term) === 1;
    }

    /**
     * Counts the DNS lookups evaluating $terms takes, following include and redirect into the records they name each
     * time they are reached, as receivers do, and leaving out a redirect beside an all mechanism. Each target is asked
     * of DNS once, and counting stops once the limit is passed, which also ends a record that includes itself.
     *
     * @param  list<string>  $terms
     * @param  array<string, list<string>|null>  $asked  each target asked so far: its SPF records, or null when it got no answer
     * @param  list<string>  $broken  filled with each include or redirect target that has no single SPF record, in words
     * @param  list<CheckFailed>  $unanswered  filled with each target lookup that got no answer
     * @param  bool  $macros  set when a target holds a macro and so was not followed
     */
    private function lookups(array $terms, array &$asked, array &$broken, array &$unanswered, bool &$macros, int $count = 0): int
    {
        // A redirect is ignored by receivers when the record has an all mechanism.
        $hasAll = array_filter($terms, fn (string $term) => preg_match('/^[+?~-]?all$/i', $term) === 1) !== [];
        foreach ($terms as $term) {
            if (! preg_match('/^[+?~-]?([a-z]+)[:=\/]?(.*)$/i', $term, $match) || ! in_array(strtolower($match[1]), self::LOOKUP_TERMS, true)
                || ($hasAll && strtolower($match[1]) === 'redirect')) {
                continue;
            }
            if (++$count > self::LOOKUP_LIMIT) {
                return $count;
            }

            $target = strtolower(rtrim($match[2], '.'));
            if (! in_array(strtolower($match[1]), ['include', 'redirect'], true) || $target === '') {
                continue;
            }
            if (str_contains($target, '%')) {
                $macros = true;

                continue;
            }

            if (! array_key_exists($target, $asked)) {
                try {
                    $asked[$target] = $this->dns->tagged($target, 'v=spf1');
                } catch (CheckFailed $e) {
                    [$asked[$target], $unanswered[]] = [null, $e];
                }
                $named = strtolower($match[1]).(strtolower($match[1]) === 'redirect' ? '=' : ':').$target;
                if ($asked[$target] !== null && count($asked[$target]) !== 1) {
                    $broken[] = $asked[$target] === [] ? "{$named} publishes no SPF record" : "{$named} publishes ".count($asked[$target]);
                }
            }
            if ($asked[$target] === null || count($asked[$target]) !== 1) {
                continue;
            }
            if (($count = $this->lookups(self::terms($asked[$target][0]), $asked, $broken, $unanswered, $macros, $count)) > self::LOOKUP_LIMIT) {
                return $count;
            }
        }

        return $count;
    }

    /**
     * What the record's all mechanism, or its absence, tells receivers about mail from any other server.
     *
     * @param  list<string>  $terms
     * @return array<string, mixed>
     */
    private function allCheck(array $terms): array
    {
        $all = null;
        foreach ($terms as $term) {
            if (preg_match('/^([+?~-]?)all$/i', $term, $match)) {
                $all = $match[1] === '' ? '+' : $match[1];
            }
        }
        $redirects = array_filter($terms, fn (string $term) => preg_match('/^redirect=/i', $term) === 1) !== [];

        return match ($all) {
            '-' => MailReport::check('pass', 'SPF all qualifier', '-all: mail from any other server fails SPF, and receivers may refuse it.'),
            '~' => MailReport::check('pass', 'SPF all qualifier', '~all: mail from any other server soft fails SPF, and receivers usually accept it but mark it suspicious.'),
            '?' => MailReport::check('warn', 'SPF all qualifier', '?all: SPF says nothing about mail from any other server, so it protects nothing.'),
            '+' => MailReport::check('fail', 'SPF all qualifier', '+all: mail from any server in the world passes SPF, so anyone can send as this domain.'),
            default => $redirects
                ? MailReport::check('info', 'SPF all qualifier', 'The record has no all mechanism and hands off to its redirect, whose all applies.')
                : MailReport::check('warn', 'SPF all qualifier', 'The record has no all mechanism, so mail from any other server gets a neutral result.'),
        };
    }
}
