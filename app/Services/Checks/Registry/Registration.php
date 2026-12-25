<?php

namespace App\Services\Checks\Registry;

use Illuminate\Support\Carbon;

/** A domain's registration as its registry publishes it, cleaned to show. */
final readonly class Registration
{
    /**
     * @param  string  $source  RDAP or WHOIS, whichever answered
     * @param  list<string>  $statuses
     * @param  list<string>  $nameservers  lowercase
     */
    public function __construct(
        public string $domain,
        public string $source,
        public ?string $registrar,
        public ?Carbon $registered,
        public ?Carbon $updated,
        public ?Carbon $expires,
        public array $statuses,
        public array $nameservers,
    ) {}
}
