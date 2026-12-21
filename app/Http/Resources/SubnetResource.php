<?php

namespace App\Http\Resources;

use App\Models\Subnet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * A subnet, for /v1/subnets. `parent` is the smallest of the client's subnets it sits inside, worked out by load();
 * `circuit` is the circuit it is the IP block of. `private` is true when the network sits inside a private or reserved
 * range (RFC 1918, carrier grade NAT, link local, IPv6 unique local). `locations` are its VLAN's on a VLAN, else its own;
 * empty means every location.
 *
 * @property Subnet $resource
 */
class SubnetResource extends PublicResource
{
    public const OBJECT = 'subnet';

    public const WITH = ['vlan.locations', 'locations', 'circuit'];

    protected static function prepare(Collection $models): void
    {
        $models->each(fn (Subnet $subnet) => $subnet->relationLoaded('parent') || $subnet->setRelation('parent', $subnet->parent()));
    }

    protected function fields(Request $request): array
    {
        $subnet = $this->resource;

        return [
            'network' => $subnet->network,
            'version' => (int) $subnet->version,
            'private' => (bool) $subnet->is_private,
            'name' => $subnet->name,
            'vlan' => $this->stub('vlan'),
            'locations' => collect($subnet->effectiveLocations())->map(fn ($location) => self::stubFor($location))->all(),
            'gateway' => $subnet->gateway,
            'dns_servers' => $subnet->dns_servers,
            'dhcp_start' => $subnet->dhcp_start,
            'dhcp_end' => $subnet->dhcp_end,
            'description' => $subnet->description,
            'parent' => $this->stub('parent'),
            'circuit' => $this->stub('circuit'),
        ];
    }
}
