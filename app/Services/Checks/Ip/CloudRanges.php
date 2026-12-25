<?php

namespace App\Services\Checks\Ip;

use App\Services\Checks\CheckFailed;
use App\Services\Checks\CheckService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The published cloud provider ranges an address falls in, with the region and service where the list gives them.
 *
 * Each provider's list is stored in a file of its own, one range per line, and read from there. A list that is missing
 * or older than 26 hours is downloaded during the lookup, by one lookup at a time. A list that cannot be had is named and
 * logged, and the other providers still match.
 */
class CloudRanges
{
    /** The providers, by the name the page shows, to the name of their stored list, in order. */
    public const PROVIDERS = ['AWS' => 'aws', 'Google Cloud' => 'google', 'Azure' => 'azure', 'Cloudflare' => 'cloudflare', 'Oracle' => 'oracle', 'DigitalOcean' => 'digitalocean'];

    /** How long a stored list is used before a lookup downloads it again, in hours. */
    private const HOURS = 26;

    /** The longest one lookup holds a list's download to itself, and waits on another's, in seconds. */
    private const LOCK_SECONDS = 120;

    private const WAIT_SECONDS = 15;

    /** Seconds to wait on a list, which can run to megabytes. */
    private const TIMEOUT = 30;

    /** The most ranges shown for one provider. */
    private const MAX_MATCHES = 10;

    private const URLS = [
        'aws' => 'https://ip-ranges.amazonaws.com/ip-ranges.json',
        'google' => 'https://www.gstatic.com/ipranges/cloud.json',
        'cloudflare' => 'https://api.cloudflare.com/client/v4/ips',
        'oracle' => 'https://docs.oracle.com/en-us/iaas/tools/public_ip_ranges.json',
        'digitalocean' => 'https://www.digitalocean.com/geo/google.csv',
    ];

    /** The page that links Azure's service tags file, whose name changes each week. */
    private const AZURE_PAGE = 'https://www.microsoft.com/en-us/download/details.aspx?id=56519';

    /** The service tags file's link, held to Microsoft's download host over HTTPS. */
    private const AZURE_FILE = '~https://download\.microsoft\.com/download/[A-Za-z0-9/._-]+/ServiceTags_Public_\d{8}\.json~';

    public function __construct(private readonly SourceHttp $http) {}

    /**
     * Each provider's ranges that cover the address, or that its list could not be read.
     *
     * @param  string  $ip  a public address in its short form
     * @return array{lists: list<array{provider: string, status: 'in'|'out'|'unanswered', matches: list<string>}>}
     */
    public function lookup(string $ip): array
    {
        $lists = [];
        foreach (array_keys(self::PROVIDERS) as $provider) {
            try {
                $matches = $this->matches($this->fresh($provider), $ip);
            } catch (RuntimeException $e) {
                CheckService::log('IP lookup source failed', $e, ['asked' => $ip, 'source' => "Cloud ranges: {$provider}"]);
                $lists[] = ['provider' => $provider, 'status' => 'unanswered', 'matches' => []];

                continue;
            }
            $lists[] = ['provider' => $provider, 'status' => $matches === [] ? 'out' : 'in', 'matches' => $matches];
        }

        return ['lists' => $lists];
    }

    /**
     * The stored ranges that cover the address, each as its prefix, region and service. Only a line of the address's
     * IP version is checked, a line at a time, since a list can hold tens of thousands.
     *
     * @return list<string>
     *
     * @throws RuntimeException when the stored list cannot be read
     */
    private function matches(string $path, string $ip): array
    {
        $file = @fopen($path, 'r');
        if ($file === false) {
            throw new RuntimeException("Cannot read the stored list {$path}.");
        }
        $separator = str_contains($ip, ':') ? ':' : '.';
        $matches = [];
        while (($line = fgets($file)) !== false && count($matches) < self::MAX_MATCHES) {
            $fields = explode("\t", rtrim($line, "\n"));
            if (str_contains($fields[0], $separator) && IpUtils::checkIp($ip, $fields[0])) {
                $matches[] = implode(', ', array_filter($fields, fn (string $field) => $field !== ''));
            }
        }
        fclose($file);

        return $matches;
    }

    /**
     * The path of the provider's stored list, downloaded and stored now when it is missing or stale.
     *
     * @throws RuntimeException when the list could not be fetched, read or stored
     */
    private function fresh(string $provider): string
    {
        $path = self::folder().'/'.self::PROVIDERS[$provider];
        if (self::isFresh($path)) {
            return $path;
        }

        $lock = Cache::lock('services.ip.cloud-ranges.'.self::PROVIDERS[$provider], self::LOCK_SECONDS);
        try {
            $lock->block(self::WAIT_SECONDS);
        } catch (LockTimeoutException $e) {
            throw new CheckFailed('The list is being downloaded by another lookup.', $e);
        }
        try {
            if (! self::isFresh($path)) {
                $this->store($provider, $path);
            }
        } finally {
            $lock->release();
        }

        return $path;
    }

    /**
     * Downloads one provider's list and stores it, one range per line. The stored list is replaced only once the new one
     * is whole, so a failure leaves it as it was. A list with no range in it is a failure, never stored.
     *
     * @throws RuntimeException when the list could not be fetched, read or stored, or held no ranges
     */
    private function store(string $provider, string $path): void
    {
        $lines = '';
        foreach ($this->ranges($provider) as [$prefix, $region, $service]) {
            $lines .= implode("\t", [$prefix, IpReport::text($region) ?? '', IpReport::text($service) ?? ''])."\n";
        }
        if ($lines === '') {
            throw new CheckFailed("{$provider}'s list held no ranges.", "no range in {$provider}'s list");
        }
        $staging = $path.'.staging-'.Str::random(8);
        if (@file_put_contents($staging, $lines) === false || ! @rename($staging, $path)) {
            @unlink($staging);
            throw new RuntimeException("Cannot store the list in {$path}.");
        }
    }

    /**
     * One provider's ranges, each as prefix, region and service, fetched now.
     *
     * @return iterable<array{0: string, 1: ?string, 2: ?string}>
     *
     * @throws CheckFailed when the list could not be fetched or read
     */
    private function ranges(string $provider): iterable
    {
        $name = "{$provider}'s list";
        $json = fn (string $url) => self::json($name, $this->http->body($name, $url, self::TIMEOUT));
        $list = fn (mixed $value) => is_array($value) ? array_filter($value, 'is_array') : [];

        if ($provider === 'Azure') {
            if (preg_match(self::AZURE_FILE, $this->http->body($name, self::AZURE_PAGE, self::TIMEOUT), $match) !== 1) {
                throw new CheckFailed('The download page links no service tags file.', 'no service tags link on '.self::AZURE_PAGE);
            }
            foreach ($list($json($match[0])['values'] ?? null) as $tag) {
                $properties = is_array($tag['properties'] ?? null) ? $tag['properties'] : [];
                foreach (is_array($properties['addressPrefixes'] ?? null) ? $properties['addressPrefixes'] : [] as $prefix) {
                    yield from self::valid($prefix, $properties['region'] ?? null, $properties['systemService'] ?? null);
                }
            }

            return;
        }

        $url = self::URLS[self::PROVIDERS[$provider]];
        if ($provider === 'DigitalOcean') {
            foreach (explode("\n", $this->http->body($name, $url, self::TIMEOUT)) as $line) {
                $fields = array_map('trim', str_getcsv($line, escape: ''));
                yield from self::valid($fields[0] ?? null, implode(', ', array_filter([$fields[3] ?? '', $fields[1] ?? ''])), null);
            }

            return;
        }

        $data = $json($url);
        $cidrs = fn (mixed $value) => is_array($value) ? array_values($value) : [];
        $data['result'] = is_array($data['result'] ?? null) ? $data['result'] : [];
        foreach (match ($provider) {
            'AWS' => array_map(fn (array $entry) => [$entry['ip_prefix'] ?? $entry['ipv6_prefix'] ?? null, $entry['region'] ?? null, $entry['service'] ?? null],
                [...$list($data['prefixes'] ?? null), ...$list($data['ipv6_prefixes'] ?? null)]),
            'Google Cloud' => array_map(fn (array $entry) => [$entry['ipv4Prefix'] ?? $entry['ipv6Prefix'] ?? null, $entry['scope'] ?? null, $entry['service'] ?? null],
                $list($data['prefixes'] ?? null)),
            'Cloudflare' => array_map(fn (mixed $prefix) => [$prefix, null, null],
                [...$cidrs($data['result']['ipv4_cidrs'] ?? null), ...$cidrs($data['result']['ipv6_cidrs'] ?? null)]),
            'Oracle' => array_merge(...array_map(fn (array $region) => array_map(fn (array $entry) => [$entry['cidr'] ?? null, $region['region'] ?? null,
                implode(', ', array_filter(is_array($entry['tags'] ?? null) ? $entry['tags'] : [], 'is_string'))], $list($region['cidrs'] ?? null)), $list($data['regions'] ?? null))),
        } as [$prefix, $region, $service]) {
            yield from self::valid($prefix, $region, $service);
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws CheckFailed when the body is not a JSON object
     */
    private static function json(string $name, string $body): array
    {
        $json = json_decode($body, true);
        if (! is_array($json)) {
            throw new CheckFailed("{$name} is not JSON.", 'the list did not decode as JSON');
        }

        return $json;
    }

    /**
     * The range when its prefix is a CIDR block, with its region and service as text or null.
     *
     * @return list<array{0: string, 1: ?string, 2: ?string}>
     */
    private static function valid(mixed $prefix, mixed $region, mixed $service): array
    {
        [$address, $length] = array_pad(explode('/', is_string($prefix) ? trim($prefix) : '', 2), 2, null);
        if ($length === null || ! ctype_digit($length) || filter_var($address, FILTER_VALIDATE_IP) === false
            || (int) $length > (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 32 : 128)) {
            return [];
        }
        $text = fn (mixed $value) => is_scalar($value) ? IpReport::text((string) $value) : null;

        return [["{$address}/{$length}", $text($region), $text($service)]];
    }

    /**
     * The folder the lists are stored in, made when it is missing.
     *
     * @throws RuntimeException when it cannot be made
     */
    private static function folder(): string
    {
        $folder = storage_path('app/ip-ranges');
        if (! is_dir($folder) && ! @mkdir($folder, 0755, true) && ! is_dir($folder)) {
            throw new RuntimeException("Cannot store the lists in {$folder}.");
        }

        return $folder;
    }

    private static function isFresh(string $path): bool
    {
        clearstatcache(true, $path);

        return is_file($path) && filemtime($path) >= now()->subHours(self::HOURS)->getTimestamp();
    }
}
