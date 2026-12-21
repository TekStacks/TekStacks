<?php

namespace App\Http\Resources;

use App\Models\Cluster;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;

/**
 * A cluster of hypervisor hosts, for /v1/clusters, with its hosts as equipment
 * stubs and how many virtual machines it holds that are not decommissioned.
 *
 * @property Cluster $resource
 */
class ClusterResource extends PublicResource
{
    public const OBJECT = 'cluster';

    public const WITH = ['location', 'hosts'];

    /** The virtual machines that are not decommissioned, counted once for the lot. */
    protected static function prepare(EloquentCollection $models): void
    {
        $missing = $models->reject(fn (Cluster $cluster) => array_key_exists('active_virtual_machines_count', $cluster->getAttributes()));
        if ($missing->isNotEmpty()) {
            (new EloquentCollection($missing->all()))->loadCount(['virtualMachines as active_virtual_machines_count' => fn ($q) => $q->active()]);
        }
    }

    protected function fields(Request $request): array
    {
        $cluster = $this->resource;

        return [
            'name' => $cluster->name,
            'platform' => $cluster->platform,
            'location' => $this->stub('location'),
            'management_url' => $cluster->management_url,
            'notes' => $cluster->notes,
            'hosts' => collect($this->related('hosts'))->sortBy(fn ($host) => $host->networkName())->map(fn ($host) => self::stubFor($host))->values()->all(),
            'virtual_machine_count' => (int) $cluster->getAttribute('active_virtual_machines_count'),
            'archived' => $cluster->isArchived(),
        ];
    }
}
