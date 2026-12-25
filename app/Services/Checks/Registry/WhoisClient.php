<?php

namespace App\Services\Checks\Registry;

use Iodev\Whois\Exceptions\ConnectionException;
use Iodev\Whois\Exceptions\WhoisException;
use Iodev\Whois\Factory;
use Iodev\Whois\Loaders\ILoader;
use Iodev\Whois\Modules\Tld\TldInfo;
use Iodev\Whois\Modules\Tld\TldServer;

/**
 * Port 43 WHOIS, for extensions whose registry has no RDAP. The registry is asked first, then the registrar it refers to
 * when the registry's answer has no expiry.
 */
class WhoisClient
{
    /** The wordings registries use to say they hold no such domain. */
    private const NOT_FOUND = '/\b(no match|not found|no entries found|no data found|no object found|not registered|nothing found|no such domain|domain not exist|status:\s*(free|available))\b/i';

    public function __construct(private readonly ILoader $loader, private readonly PublicHost $hosts) {}

    /**
     * @return array<string, mixed>|false|null expires, registered and updated as timestamps or null, registrar, and
     *                                         statuses and nameservers as lists; false when the registry holds no such
     *                                         domain; null when no WHOIS server is known for the extension
     *
     * @throws RefusedHost when the registry's WHOIS server is not one a lookup may connect to
     * @throws UnreadableWhois when its answer names no domain and does not say the domain is missing
     * @throws ConnectionException|WhoisException when it cannot be asked
     */
    public function lookup(string $domain): array|false|null
    {
        $module = Factory::get()->createWhois(new GuardedWhoisLoader($this->loader, $this->hosts))->getTldModule();
        $servers = $module->matchServers($domain, true);
        // The most specific zone wins, so acme.co.uk asks the .co.uk server rather than a broader .uk entry.
        usort($servers, fn (TldServer $a, TldServer $b) => strlen($b->getZone()) <=> strlen($a->getZone()));
        $server = $servers[0] ?? null;
        if ($server === null) {
            return null;
        }

        $response = $module->loadResponse($server, $domain);
        $info = $server->getParser()->parseResponse($response);
        if ($info === null) {
            return preg_match(self::NOT_FOUND, (string) $response->text) === 1 ? false : throw new UnreadableWhois((string) $response->text);
        }
        $referral = strtolower(trim((string) $info->whoisServer));
        if (! $info->expirationDate && $referral !== '' && $referral !== strtolower($server->getHost()) && ! $server->isCentralized()) {
            try {
                $info = $server->getParser()->parseResponse($module->loadResponse($server, $domain, false, $referral)) ?? $info;
            } catch (ConnectionException|WhoisException) {
                // The registrar's copy only adds to the registry's answer.
            }
        }

        return self::read($info);
    }

    /** @return array{expires: ?int, registrar: ?string, registered: ?int, updated: ?int, statuses: list<string>, nameservers: list<string>} */
    private static function read(TldInfo $info): array
    {
        $strings = fn ($values) => array_values(array_filter(is_array($values) ? $values : [], fn ($value) => is_string($value) && $value !== ''));

        return ['expires' => $info->expirationDate ? (int) $info->expirationDate : null, 'registrar' => $info->registrar ?: null,
            'registered' => $info->creationDate ? (int) $info->creationDate : null, 'updated' => $info->updatedDate ? (int) $info->updatedDate : null,
            'statuses' => $strings($info->states), 'nameservers' => $strings($info->nameServers)];
    }
}
