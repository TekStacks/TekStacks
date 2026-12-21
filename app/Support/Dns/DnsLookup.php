<?php

namespace App\Support\Dns;

use Illuminate\Container\Attributes\Bind;

#[Bind(SystemDnsLookup::class)]
interface DnsLookup
{
    /** @return list<string> the TXT strings at $name */
    public function txt(string $name): array;

    /** @return list<string> the CNAME targets at $name, lowercase, without the trailing dot */
    public function cname(string $name): array;
}
