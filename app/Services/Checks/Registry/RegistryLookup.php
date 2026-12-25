<?php

namespace App\Services\Checks\Registry;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\NoPublishedExpiry;
use App\Support\OutboundFailure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Iodev\Whois\Exceptions\ConnectionException as WhoisConnectionException;
use Iodev\Whois\Exceptions\WhoisException;

/**
 * A domain's registration from its registry: RDAP when the registry has it, with the registrar's own record when the
 * registry's leaves out the expiry or the registrar, and port 43 WHOIS when it has no RDAP.
 */
class RegistryLookup
{
    public function __construct(private readonly RdapClient $rdap, private readonly WhoisClient $whois) {}

    /**
     * A domain's expiry and registrar.
     *
     * @return array{expires: Carbon, registrar: ?string}
     *
     * @throws NoPublishedExpiry when nothing publishes a usable expiry for the domain, or no registry is known for its
     *                           extension; it carries the registrar when the registry names one
     * @throws CheckFailed with words fit to show when the registry list or the registry cannot be asked, its answer is
     *                     an error or cannot be read, or it holds no such domain
     */
    public function find(string $domain): array
    {
        $found = $this->look($domain, ' It is tried again tomorrow.');
        if ($found === null) {
            throw new NoPublishedExpiry('No registry is known for .'.self::extension($domain).' domains, so the date recorded here is kept.');
        }
        ['expires' => $expires, 'registrar' => $registrar] = $found;
        if ($expires === null) {
            throw new NoPublishedExpiry("The registry for {$domain} publishes no expiry, so the date recorded here is kept.", registrar: self::text($registrar));
        }
        $date = self::date($expires);
        if ($date === null) {
            throw new NoPublishedExpiry("The registry for {$domain} publishes no usable expiry, so the date recorded here is kept.", $expires, self::text($registrar));
        }

        return ['expires' => $date, 'registrar' => self::text($registrar)];
    }

    /**
     * A domain's whole registration, for a person to read.
     *
     * @throws CheckFailed with words fit to show when the registry list or the registry cannot be asked, its answer is
     *                     an error or cannot be read, it holds no such domain, or no registry is known for its extension
     */
    public function registration(string $domain): Registration
    {
        $found = $this->look($domain, ' Try again in a few minutes.');
        if ($found === null) {
            throw new CheckFailed('No registry is known for .'.self::extension($domain).' domains.');
        }
        $date = fn (?string $value) => $value === null ? null : self::date($value);
        $list = fn (array $values) => array_values(array_unique(array_filter(array_map(fn (string $value) => self::text($value), array_slice($values, 0, 20)))));

        return new Registration($domain, $found['source'], self::text($found['registrar']), $date($found['registered']), $date($found['updated']),
            $date($found['expires']), $list($found['statuses']), array_map('strtolower', $list($found['nameservers'])));
    }

    /**
     * What the registry publishes for a domain, as published: the source, the dates, the registrar, the statuses and the
     * nameservers.
     *
     * @param  string  $retry  the sentence that follows a failure that may pass
     * @return array<string, mixed>|null null when no registry is known for the domain's extension
     *
     * @throws CheckFailed
     */
    private function look(string $domain, string $retry): ?array
    {
        try {
            $base = $this->rdap->serverFor(self::extension($domain));
        } catch (RefusedHost|ConnectionException|BootstrapUnavailable $e) {
            throw new CheckFailed('The list of domain registries could not be loaded.'.$retry, $e instanceof BootstrapUnavailable ? $e->response : $e);
        }

        return $base === null ? $this->whois($domain, $retry) : $this->rdap($domain, rtrim($base, '/').'/domain/'.$domain, $retry);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws CheckFailed
     */
    private function rdap(string $domain, string $url, string $retry): array
    {
        $record = $this->record($domain, $url, $retry);
        $found = self::fromRdap($record);
        $link = $found['expires'] === null || $found['registrar'] === null ? $record->registrarLink($url) : null;
        if ($link !== null) {
            try {
                $theirs = self::fromRdap($this->record($domain, $link, $retry));
                foreach ($found as $key => $value) {
                    $found[$key] = $value ?: $theirs[$key];
                }
            } catch (CheckFailed $e) {
                OutboundFailure::log('Registrar record could not be read', is_object($e->cause) ? $e->cause : $e, ['asked' => $link]);
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private static function fromRdap(RdapRecord $record): array
    {
        return ['source' => 'RDAP', 'expires' => $record->expiry(), 'registrar' => $record->registrar(), 'registered' => $record->registered(),
            'updated' => $record->updated(), 'statuses' => $record->statuses(), 'nameservers' => $record->nameservers()];
    }

    /** @throws CheckFailed */
    private function record(string $domain, string $url, string $retry): RdapRecord
    {
        try {
            $response = $this->rdap->get($url);
        } catch (RefusedHost $e) {
            throw self::refused($domain, $e);
        } catch (ConnectionException $e) {
            throw new CheckFailed("The registration lookup for {$domain} ".self::unreachable($e->getMessage()).'.'.$retry, $e);
        }
        if ($response->status() === 404) {
            throw new CheckFailed("No registration was found for {$domain}.", $response);
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new CheckFailed("The registration lookup for {$domain} answered with an error ({$response->status()}).".$retry, $response);
        }

        return new RdapRecord($response->json());
    }

    /**
     * @return array<string, mixed>|null null when no registry is known for the domain's extension
     *
     * @throws CheckFailed
     */
    private function whois(string $domain, string $retry): ?array
    {
        try {
            $found = $this->whois->lookup($domain);
        } catch (RefusedHost $e) {
            throw self::refused($domain, $e);
        } catch (UnreadableWhois $e) {
            throw new CheckFailed("The WHOIS answer for {$domain} could not be read.".$retry, $e);
        } catch (WhoisConnectionException|WhoisException $e) {
            throw new CheckFailed("The WHOIS lookup for {$domain} could not connect.".$retry, $e);
        }
        if ($found === null) {
            return null;
        }
        if ($found === false) {
            throw new CheckFailed("No registration was found for {$domain}.");
        }
        $timestamp = fn (?int $value) => $value === null ? null : '@'.$value;

        return ['source' => 'WHOIS', 'expires' => $timestamp($found['expires']), 'registrar' => $found['registrar'], 'registered' => $timestamp($found['registered']),
            'updated' => $timestamp($found['updated']), 'statuses' => $found['statuses'], 'nameservers' => $found['nameservers']];
    }

    /** The domain's extension: com for acme.com. */
    private static function extension(string $domain): string
    {
        return substr((string) strrchr('.'.$domain, '.'), 1);
    }

    private static function refused(string $domain, RefusedHost $e): CheckFailed
    {
        return new CheckFailed("The registry for {$domain} was not asked: {$e->host} has no public address.", $e);
    }

    /**
     * A date as RDAP (RFC 3339) or WHOIS (a timestamp) gives it, as a day; null when it is neither, or falls before
     * 1985, when the first domain was registered, or more than 20 years ahead, past any registration term.
     */
    private static function date(string $value): ?Carbon
    {
        if (! preg_match('/^(@\d+|\d{4}-\d{2}-\d{2}([T ][\d:.]+)?(Z|[+-]\d{2}:?\d{2})?)$/', $value)) {
            return null;
        }
        $date = rescue(fn () => Carbon::parse($value)->startOfDay(), report: false);

        return $date !== null && $date->year >= 1985 && $date->lte(now()->addYears(20)) ? $date : null;
    }

    /** What went wrong connecting, in words, from a cURL error: timed out, refused, not found, or could not connect. */
    private static function unreachable(string $error): string
    {
        return match (preg_match('/cURL error (\d+)\b/', $error, $code) === 1 ? (int) $code[1] : null) {
            28 => 'timed out',
            7 => 'was refused',
            6 => 'could not find its server',
            default => 'could not connect',
        };
    }

    /** Text from a registry, as one line of valid UTF-8 without control characters. */
    private static function text(?string $value): ?string
    {
        $value = $value === null ? '' : trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', mb_scrub($value, 'UTF-8')));

        return $value === '' ? null : Str::limit($value, 200);
    }
}
