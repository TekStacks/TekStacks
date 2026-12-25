<?php

namespace App\Services\Checks\Registry;

use Iodev\Whois\Exceptions\ConnectionException;
use Iodev\Whois\Exceptions\WhoisException;
use Iodev\Whois\Loaders\ILoader;

/**
 * Port 43 to a WHOIS host's checked address. The host is resolved and checked first, and the connection goes to the
 * address that was checked rather than to the name. The answer is cleaned to valid UTF-8.
 */
final class GuardedWhoisLoader implements ILoader
{
    public function __construct(private readonly ILoader $loader, private readonly PublicHost $hosts) {}

    /**
     * @throws RefusedHost when the host is not one a lookup may connect to
     * @throws ConnectionException|WhoisException when the host cannot be asked
     */
    public function loadText($whoisHost, $query)
    {
        return mb_scrub((string) $this->loader->loadText($this->hosts->address((string) $whoisHost), $query), 'UTF-8');
    }
}
