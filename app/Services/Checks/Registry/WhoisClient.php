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
 * when the registry's answer has no expiry, or always when asked for everything.
 */
class WhoisClient
{
    /** The wordings registries use to say they hold no such domain. */
    private const NOT_FOUND = '/\b(no match|not found|no entries found|no data found|no object found|not registered|nothing found|no such domain|domain not exist|status:\s*(free|available))\b/i';

    public function __construct(private readonly ILoader $loader, private readonly PublicHost $hosts) {}

    /**
     * @param  bool  $all  ask the registrar the registry refers to even when the registry's answer has the expiry
     * @return array<string, mixed>|false|null expires, registered and updated as timestamps or null, registrar,
     *                                         statuses and nameservers as lists, whether the registrar could not be
     *                                         asked, and each reply with who sent it and from which server; false when the registry holds no such domain; null when no WHOIS
     *                                         server is known for the extension
     *
     * @throws RefusedHost when the registry's WHOIS server is not one a lookup may connect to
     * @throws UnreadableWhois when its answer names no domain and does not say the domain is missing
     * @throws ConnectionException|WhoisException when it cannot be asked
     */
    public function lookup(string $domain, bool $all = false): array|false|null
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
        $replies = [['from' => 'Registry', 'server' => $server->getHost(), 'text' => (string) $response->text]];
        $referral = strtolower(trim((string) $info->whoisServer));
        $failed = false;
        if (($all || ! $info->expirationDate) && $referral !== '' && $referral !== strtolower($server->getHost()) && ! $server->isCentralized()) {
            try {
                $answer = $module->loadResponse($server, $domain, false, $referral);
                if (trim((string) $answer->text) === '') {
                    $failed = true;
                } else {
                    $replies[] = ['from' => 'Registrar', 'server' => $referral, 'text' => (string) $answer->text];
                    $theirs = $server->getParser()->parseResponse($answer);
                    // The registrar's copy stands in for the registry's answer only when that has no expiry.
                    $info = ! $info->expirationDate && $theirs !== null ? $theirs : $info;
                }
            } catch (ConnectionException|WhoisException) {
                $failed = true;
            }
        }

        return self::read($info) + ['registrar_failed' => $failed, 'replies' => $replies];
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
