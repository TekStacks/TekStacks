<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;
use App\Support\TypedIp;
use Illuminate\Support\Facades\Cache;

/** Whether an address is a Tor exit, by the Tor Project's bulk exit list, kept a day once it loads. */
class TorExits
{
    private const URL = 'https://check.torproject.org/torbulkexitlist';

    private const CACHE_KEY = 'services.ip.tor-exits';

    public function __construct(private readonly SourceHttp $http) {}

    /**
     * @param  string  $ip  a public address in its short form
     * @return array{exit: bool}
     *
     * @throws CheckFailed when the list could not be fetched or held no addresses; a failed fetch is not kept, so the next lookup asks again
     */
    public function lookup(string $ip): array
    {
        $exits = Cache::get(self::CACHE_KEY);
        if (! is_array($exits)) {
            $body = $this->http->body("The Tor Project's exit list", self::URL);
            $exits = array_fill_keys(array_filter(array_map(fn (string $line) => TypedIp::clean($line), explode("\n", $body))), true);
            if ($exits === []) {
                throw new CheckFailed("The Tor Project's exit list held no addresses. Try again in a few minutes.", 'no address in the list: '.mb_strcut($body, 0, 200));
            }
            Cache::put(self::CACHE_KEY, $exits, now()->addDay());
        }

        return ['exit' => isset($exits[$ip])];
    }
}
