<?php

namespace App\Services;

use App\Models\Service;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a domain's DNS is hosted, read from its nameservers: the DNS provider they belong to, and the one service of
 * the client that matches it.
 */
final class DnsHost
{
    /** Nameserver patterns and the DNS provider each belongs to. */
    private const PROVIDERS = [
        '/(^|\.)cloudflare\.com$/' => 'Cloudflare',
        '/\.awsdns-\d+\.(com|net|org|co\.uk)$/' => 'Amazon Route 53',
        '/\.azure-dns\.(com|net|org|info)$/' => 'Azure DNS',
        '/^ns-cloud-[a-z]\d+\.googledomains\.com$/' => 'Google Cloud DNS',
        '/\.domaincontrol\.com$/' => 'GoDaddy',
        '/\.registrar-servers\.com$/' => 'Namecheap',
        '/\.digitalocean\.com$/' => 'DigitalOcean',
        '/\.linode\.com$/' => 'Linode',
        '/\.hetzner\.(com|de)$/' => 'Hetzner',
        '/\.ovh\.(net|ca)$/' => 'OVHcloud',
        '/\.gandi\.net$/' => 'Gandi',
        '/\.dnsimple(-edge)?\.(com|net|org)$/' => 'DNSimple',
        '/\.nsone\.net$/' => 'NS1',
        '/\.dnsmadeeasy\.com$/' => 'DNS Made Easy',
        '/\.ultradns\.(com|net|org|biz)$/' => 'UltraDNS',
        '/\.vercel-dns\.com$/' => 'Vercel',
        '/\.hover\.com$/' => 'Hover',
        '/\.name\.com$/' => 'Name.com',
        '/\.porkbun\.com$/' => 'Porkbun',
        '/\.worldnic\.com$/' => 'Network Solutions',
        '/\.ui-dns\.(com|de|org|biz)$/' => 'IONOS',
        '/\.wixdns\.net$/' => 'Wix',
        '/\.squarespacedns\.com$/' => 'Squarespace',
        '/\.he\.net$/' => 'Hurricane Electric',
        '/\.bluehost\.com$/' => 'Bluehost',
        '/\.dreamhost\.com$/' => 'DreamHost',
    ];

    private const HOST = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/';

    /**
     * Nameservers as stored: lowercase host names without the trailing dot, sorted, at most 13. Anything that is not a
     * host name is dropped.
     *
     * @param  list<string>  $nameservers
     * @return list<string>
     */
    public static function clean(array $nameservers): array
    {
        $clean = array_unique(array_filter(array_map(fn (string $name) => strtolower(rtrim(trim($name), '.')), $nameservers),
            fn (string $name) => strlen($name) <= 253 && preg_match(self::HOST, $name) === 1));
        sort($clean);

        return array_slice(array_values($clean), 0, 13);
    }

    /**
     * The services a domain's DNS can be hosted at: the client's (the current one when adding), apart from domains,
     * certificates and the domain itself.
     *
     * @return Builder<Service>
     */
    public static function hosts(?Service $domain): Builder
    {
        return Service::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $domain?->organization_id ?? app(Tenancy::class)->organization()->getKey())
            ->whereNotIn('kind', ['domain', 'certificate'])->when($domain?->exists, fn ($q) => $q->whereKeyNot($domain->getKey()));
    }

    /**
     * What the nameservers say DNS hosted at should be: the one active service whose name or vendor is their DNS
     * provider, else the provider's name. Null when they belong to no known provider, or to more than one.
     *
     * @param  list<string>  $nameservers  as clean() gives them
     */
    public static function found(?Service $domain, array $nameservers): Service|string|null
    {
        $providers = array_unique(array_map(fn (string $name) => self::provider($name), $nameservers));
        if (count($providers) !== 1 || ($provider = reset($providers)) === null) {
            return null;
        }
        $key = ServiceForm::nameKey($provider);
        $matches = self::hosts($domain)->where('status', 'active')->with('vendor')->get()
            ->filter(fn (Service $host) => ServiceForm::nameKey($host->name) === $key || ($host->vendor && ServiceForm::nameKey($host->vendor->name) === $key));

        return $matches->count() === 1 ? $matches->first() : $provider;
    }

    private static function provider(string $nameserver): ?string
    {
        foreach (self::PROVIDERS as $pattern => $provider) {
            if (preg_match($pattern, $nameserver) === 1) {
                return $provider;
            }
        }

        return null;
    }
}
