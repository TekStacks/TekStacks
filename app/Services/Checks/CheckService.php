<?php

namespace App\Services\Checks;

use App\Auth\Actor;
use App\Models\Service;
use App\Notifications\Services\ServiceChecksFailing;
use App\Renewals\ReminderList;
use App\Services\Checks\Registry\RegistryLookup;
use App\Services\ServiceForm;
use App\Services\Services;
use App\Support\OutboundFailure;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Checks a certificate's expiry on its hostnames, or a domain's at its registry, and keeps what was found beside the
 * record. A certificate's expiry and issuer are then set from what its hostnames serve, and a domain's expiry from its
 * registry and its nameservers from DNS, through the Services write class. A check that reads no date keeps the
 * recorded one and its reason, and the third such daily check in a row tells whoever its renewal reminders reach. An internal
 * certificate is never checked, so its typed date stands.
 */
class CheckService
{
    public const FAILURES_TO_NOTIFY = 3;

    public function __construct(private CertificateReader $certificates, private RegistryLookup $registry, private Services $services, private Nameservers $nameservers) {}

    public static function checks(Service $service): bool
    {
        return $service->status === 'active' && ($service->kind === 'certificate' ? ! $service->internal && $service->hostnameList() !== [] : $service->kind === 'domain');
    }

    /** The service's name as a domain to look up, lowercase; null when it is not a domain. */
    public static function domainName(string $name): ?string
    {
        $domain = strtolower(trim($name));

        return preg_match('/^(?=.{1,253}$)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $domain) ? $domain : null;
    }

    /**
     * @param  ?Actor  $actor  who asked for the check, or null for the daily check
     * @return ?string the registrar a domain's registry named, or null when it named none or nothing was asked
     */
    public function __invoke(Service $service, ?Actor $actor = null): ?string
    {
        if (! self::checks($service)) {
            return null;
        }

        [$issuer, $registrar] = [null, null];
        try {
            [$expires, $detail, $problem, $issuer] = $service->kind === 'certificate' ? $this->certificate($service) : [...$this->domain($service, $registrar), null];
        } catch (Throwable $e) {
            [$expires, $detail, $problem] = [null, null, $e instanceof RuntimeException ? $e->getMessage() : 'The check could not be completed.'];
            $registrar = $e instanceof NoPublishedExpiry ? $e->registrar : null;
            $this->logFailure($service, $service->kind === 'domain' ? strtolower(trim($service->name)) : implode(', ', $service->hostnameList()), $e);
        }

        if ($service->kind === 'certificate' && $expires !== null) {
            $this->services->takeCheckedCertificate($actor, $service, $expires, $issuer);
        }
        if ($service->kind === 'domain' && $expires !== null) {
            $this->services->takeCheckedExpiry($actor, $service, $expires);
        }
        if ($service->kind === 'domain' && ($domain = self::domainName($service->name)) !== null) {
            $this->services->takeCheckedNameservers($actor, $service, $this->nameservers->of($domain));
        }
        $service->forceFill(['checked_at' => now(), 'found_expires_on' => $expires, 'found_detail' => $detail === null ? null : Str::limit($detail, 252),
            'check_problem' => $problem === null ? null : Str::limit($problem, 252)])->saveQuietly();
        $this->countFailure($service, $expires === null, $actor === null);

        return $registrar;
    }

    /**
     * Checks a service just added or edited: a domain with no vendor also takes the active vendor its registrar matches.
     * A registrar that is not a vendor is never added.
     */
    public function lookUp(Service $service, ?Actor $actor): void
    {
        $registrar = $this($service, $actor);
        $vendor = $service->kind === 'domain' && blank($service->vendor_id) ? ServiceForm::vendorNamed($registrar) : null;
        if ($vendor !== null && $vendor->archived_at === null) {
            $this->services->save($actor, $service, ['vendor_id' => $vendor->getKey()]);
        }
    }

    /**
     * Counts a daily check that read no date, or starts the count again after any check that did. The check that makes
     * it FAILURES_TO_NOTIFY in a row owes the notice to everyone the record's renewal reminders reach, while the company
     * sends reminders and the record has not turned them off, and every daily failure from then on sends what is still owed. The count only moves from the value
     * this check read, so two checks at once never both send.
     */
    private function countFailure(Service $service, bool $failed, bool $daily): void
    {
        $read = (int) $service->check_failures;
        $count = $failed ? ($daily ? $read + 1 : $read) : 0;
        if ($count === $read) {
            return;
        }
        $moved = $service->newQueryWithoutScopes()->whereKey($service->getKey())->where('check_failures', $read)
            ->toBase()->update(['check_failures' => $count]);
        $service->forceFill(['check_failures' => $count])->syncOriginalAttribute('check_failures');

        $tenant = app(Tenancy::class)->tenant();
        if ($moved !== 1 || $count < self::FAILURES_TO_NOTIFY || $service->reminders_off || ! ($tenant->settings['service_reminders'] ?? false)) {
            return;
        }
        $organization = $service->organization()->withoutGlobalScope(TenantScope::class)->first();
        $list = ReminderList::for($organization);
        $recipients = $list->recipients($service->subscribers()->get());
        $owed = $count === self::FAILURES_TO_NOTIFY ? array_map(fn (array $to) => self::address($to[0]), $recipients) : ($service->checks_notice_owed ?? []);
        foreach ($recipients as [$to, $listed]) {
            if (! in_array($address = self::address($to), $owed, true)) {
                continue;
            }
            // A refused mail stays owed and is reported, so the other recipients and the rest of the check carry on.
            try {
                $to->notify(new ServiceChecksFailing($service, $tenant, $organization->name, $listed, $list->yours()));
                $owed = array_values(array_diff($owed, [$address]));
            } catch (Throwable $e) {
                report($e);
            }
        }
        $service->newQueryWithoutScopes()->whereKey($service->getKey())->toBase()->update(['checks_notice_owed' => $owed === [] ? null : json_encode($owed)]);
        $service->forceFill(['checks_notice_owed' => $owed === [] ? null : $owed])->syncOriginalAttribute('checks_notice_owed');
    }

    /** The address a recipient is mailed at, lowercased, which marks them owed the notice. */
    private static function address(object $to): string
    {
        return mb_strtolower(trim((string) ($to instanceof AnonymousNotifiable ? $to->routes['mail'] : $to->email)));
    }

    /**
     * Reads what the certificate's hostnames serve.
     *
     * @return array{0: ?Carbon, 1: ?string, 2: ?string, 3: ?string} the expiry, what was found, the problems and the issuer
     */
    private function certificate(Service $service): array
    {
        $found = $this->served($service->hostnameList(), 'Service check failed', ['service' => $service->public_id, 'kind' => $service->kind]);

        return [$found['expires'], $found['detail'], $found['problem'], $found['issuer']];
    }

    /**
     * Reads what up to 10 hostnames serve: the soonest expiry among the certificates that cover their hostname, with its
     * issuer, or only the problems when none could be read. A certificate that does not cover its hostname is a
     * problem, never a date. A wildcard entry is read on its domain and counts only when the certificate served there
     * carries that wildcard. Each problem is logged under $what with $context.
     *
     * @param  list<string>  $hostnames  the names the certificate is recorded to cover, wildcards included
     * @param  array<string, mixed>  $context  what the log names besides the hostname asked
     * @return array{expires: ?Carbon, issuer: ?string, detail: ?string, problem: ?string} what was read
     */
    public function served(array $hostnames, string $what, array $context = []): array
    {
        $soonest = null;
        $problems = [];
        foreach (array_slice($hostnames, 0, 10) as $hostname) {
            $host = preg_replace('/^\*\./', '', $hostname);
            try {
                $found = $this->certificates->read($host);
            } catch (RuntimeException $e) {
                $problems[] = $e->getMessage();
                self::log($what, $e, $context + ['asked' => $host]);

                continue;
            }
            $wildcard = str_starts_with($hostname, '*.');
            if ($wildcard ? ! $this->carries($found['names'], $hostname) : ! $this->covers($found['names'], $host)) {
                $problems[] = $problem = "The certificate on {$host} does not cover ".($wildcard ? "{$hostname}." : 'that name.');
                Log::warning($what, $context + ['asked' => $host, 'error' => $problem, 'names' => $found['names']]);

                continue;
            }
            if ($soonest === null || $found['expires']->lt($soonest['expires'])) {
                $soonest = $found + ['host' => $host];
            }
        }
        $problem = $problems ? implode(' ', $problems) : null;
        if ($soonest === null) {
            return ['expires' => null, 'issuer' => null, 'detail' => null, 'problem' => $problem];
        }

        return ['expires' => $soonest['expires'], 'issuer' => $soonest['issuer'], 'detail' => 'Issued by '.$soonest['issuer'].', served on '.$soonest['host'], 'problem' => $problem];
    }

    /**
     * @param  ?string  $registrar  set to the registrar the registry names
     * @return array{0: Carbon, 1: string, 2: null}
     */
    private function domain(Service $service, ?string &$registrar): array
    {
        $domain = self::domainName($service->name);
        if ($domain === null) {
            throw new RuntimeException('The name is not a domain, so it cannot be looked up. Name the service after the domain, such as acme.com.');
        }
        $found = $this->registry->find($domain);
        $registrar = $found['registrar'];

        return [$found['expires'], $found['registrar'] ? 'Registered with '.$found['registrar'] : 'Registration found', null];
    }

    /** Writes what was asked and why it failed to the log, so the cause outlives the message on the record. */
    private function logFailure(Service $service, string $asked, Throwable $e): void
    {
        self::log('Service check failed', $e, ['service' => $service->public_id, 'kind' => $service->kind, 'asked' => $asked]);
    }

    /**
     * Logs a failed check or lookup with its cause: what a CheckFailed wraps, else the exception itself.
     *
     * @param  array<string, mixed>  $context  what was asked
     */
    public static function log(string $what, Throwable $e, array $context): void
    {
        $cause = $e instanceof CheckFailed ? $e->cause : $e;
        if ($cause === null || is_string($cause)) {
            Log::warning($what, $context + ['error' => $cause ?? $e->getMessage()]);
        } else {
            OutboundFailure::log($what, $cause, $context);
        }
    }

    /** @param  list<string>  $names  the names a served certificate carries */
    private function carries(array $names, string $wildcard): bool
    {
        foreach ($names as $name) {
            if (strcasecmp($name, $wildcard) === 0) {
                return true;
            }
        }

        return false;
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
