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
     * @param  string|null  $problem  why the registration is incomplete, when a source could not be read
     * @param  list<array{from: string, source: string, server: string, text: string, cut: bool}>  $replies  the full replies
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
        public ?string $problem = null,
        public array $replies = [],
    ) {}

    /**
     * Rules a saved Whois lookup meets, so it is drawn the same as a fresh one: the summary and at most a registry and a
     * registrar reply, each within the size limit. Unknown keys are left out of what passes.
     *
     * @return array<string, string>
     */
    public static function savedRules(string $prefix): array
    {
        $text = 'present|nullable|string|max:255';

        return [
            $prefix => 'required|array',
            "{$prefix}.domain" => 'required|string|max:255',
            "{$prefix}.source" => 'required|in:RDAP,WHOIS',
            "{$prefix}.registrar" => $text,
            "{$prefix}.registered" => $text,
            "{$prefix}.updated" => $text,
            "{$prefix}.expires" => $text,
            "{$prefix}.statuses" => 'present|array|max:20',
            "{$prefix}.statuses.*" => 'string|max:255',
            "{$prefix}.nameservers" => 'present|array|max:20',
            "{$prefix}.nameservers.*" => 'string|max:255',
            "{$prefix}.problem" => $text,
            "{$prefix}.replies" => 'present|array|max:2',
            "{$prefix}.replies.*.from" => 'required|in:Registry,Registrar',
            "{$prefix}.replies.*.source" => 'required|in:RDAP,WHOIS',
            "{$prefix}.replies.*.server" => 'required|string|max:255',
            "{$prefix}.replies.*.text" => 'required|string|max:'.RegistryLookup::REPLY_LIMIT,
            "{$prefix}.replies.*.cut" => 'required|boolean',
        ];
    }
}
