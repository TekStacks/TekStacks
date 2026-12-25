<?php

namespace App\Support\Dns;

use Illuminate\Container\Attributes\Bind;

/** One DNS question put to one named server. */
#[Bind(NetDns2Probe::class)]
interface DnsProbe
{
    /**
     * Asks a server directly. Recursion is off unless asked for, so an authoritative server answers only for its own
     * zones.
     */
    public function ask(string $server, string $name, string $type, bool $recurse = false): DnsAnswer;
}
