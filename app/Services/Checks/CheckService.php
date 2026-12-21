<?php

namespace App\Services\Checks;

use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Checks a certificate's expiry on its hostnames, or a domain's in public registration data (RDAP), and keeps what was
 * found beside the record. The record's own expiry is never changed here; the service page offers to use the found
 * date.
 */
class CheckService
{
    public function __construct(private CertificateReader $certificates) {}

    public static function checks(Service $service): bool
    {
        return $service->status === 'active' && ($service->kind === 'certificate' ? $service->hostnameList() !== [] : $service->kind === 'domain');
    }

    public function __invoke(Service $service): void
    {
        if (! self::checks($service)) {
            return;
        }

        try {
            [$expires, $detail, $problem] = $service->kind === 'certificate' ? $this->certificate($service) : $this->domain($service);
        } catch (Throwable $e) {
            [$expires, $detail, $problem] = [null, null, $e instanceof RuntimeException ? $e->getMessage() : 'The check could not be completed.'];
        }

        $service->forceFill(['checked_at' => now(), 'found_expires_on' => $expires, 'found_detail' => $detail, 'check_problem' => $problem])->saveQuietly();
    }

    /** @return array{0: Carbon, 1: string, 2: ?string} The soonest expiry across its hostnames. */
    private function certificate(Service $service): array
    {
        $soonest = null;
        $problems = [];
        foreach (array_slice($service->hostnameList(), 0, 10) as $hostname) {
            $host = preg_replace('/^\*\./', '', $hostname);
            try {
                $found = $this->certificates->read($host);
            } catch (RuntimeException $e) {
                $problems[] = $e->getMessage();

                continue;
            }
            if (! $this->covers($found['names'], $host)) {
                $problems[] = "The certificate on {$host} does not cover that name.";
            }
            if ($soonest === null || $found['expires']->lt($soonest['expires'])) {
                $soonest = $found + ['host' => $host];
            }
        }
        if ($soonest === null) {
            throw new RuntimeException(implode(' ', $problems));
        }

        return [$soonest['expires'], 'Issued by '.$soonest['issuer'].', served on '.$soonest['host'], $problems ? implode(' ', $problems) : null];
    }

    /** @return array{0: Carbon, 1: string, 2: null} */
    private function domain(Service $service): array
    {
        $domain = strtolower(trim($service->name));
        if (! preg_match('/^(?=.{1,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $domain)) {
            throw new RuntimeException('The name is not a domain, so it cannot be looked up. Name the service after the domain, such as acme.com.');
        }
        $response = Http::timeout(15)->accept('application/rdap+json')->get('https://rdap.org/domain/'.$domain);
        if ($response->status() === 404) {
            throw new RuntimeException("No registration was found for {$domain}.");
        }
        if (! $response->successful()) {
            throw new RuntimeException('The registration lookup did not answer. It is tried again tomorrow.');
        }
        $expiration = collect($response->json('events', []))->firstWhere('eventAction', 'expiration')['eventDate'] ?? null;
        if (! $expiration) {
            throw new RuntimeException("The registry for {$domain} does not publish its expiry.");
        }
        $registrar = collect($response->json('entities', []))->first(fn ($e) => in_array('registrar', $e['roles'] ?? [], true));
        $name = collect($registrar['vcardArray'][1] ?? [])->firstWhere(0, 'fn')[3] ?? null;

        return [Carbon::parse($expiration)->startOfDay(), $name ? 'Registered with '.$name : 'Registration found', null];
    }

    /** @param  list<string>  $names */
    private function covers(array $names, string $host): bool
    {
        $parent = substr($host, strpos($host, '.') + 1);
        foreach ($names as $name) {
            if (strcasecmp($name, $host) === 0 || (str_starts_with($name, '*.') && substr_count($host, '.') >= 2 && strcasecmp(substr($name, 2), $parent) === 0)) {
                return true;
            }
        }

        return false;
    }
}
