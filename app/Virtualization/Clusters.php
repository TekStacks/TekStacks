<?php

namespace App\Virtualization;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\Location;
use App\Network\NetworkForms;
use App\Tenancy\OrganizationScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A client's clusters: add, edit, archive, and which hosts are in one. On every plan, with network.manage. Never
 * deleted: archived, a cluster is no longer offered and keeps its history.
 */
final class Clusters
{
    /**
     * @param  array<string, mixed>  $data  name, platform, location_id (an integer key in the client), management_url,
     *                                      notes
     */
    public function add(?Actor $actor, array $data): Cluster
    {
        Authorize::to($actor, 'network.manage');

        return Cluster::create($this->validated(null, $data));
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, Cluster $cluster, array $data): Cluster
    {
        Authorize::to($actor, 'network.manage');

        $cluster->update($this->validated($cluster, $data));

        return $cluster;
    }

    public function archive(?Actor $actor, Cluster $cluster, bool $archived = true): Cluster
    {
        Authorize::to($actor, 'network.manage');

        $cluster->forceFill(['archived_at' => $archived ? ($cluster->archived_at ?? now()) : null])->save();

        return $cluster;
    }

    /** Removes a cluster, for an import undone before anything used it. */
    public function delete(?Actor $actor, Cluster $cluster): void
    {
        Authorize::to($actor, 'network.manage');

        $cluster->delete();
    }

    /**
     * Makes a server or storage with a hypervisor one of the cluster's hosts; virtual machines on it as a standalone
     * host join too.
     */
    public function addHost(?Actor $actor, Cluster $cluster, Asset $host): Asset
    {
        Authorize::to($actor, 'network.manage');
        if ($host->isDisposed()) {
            throw new Conflict('Disposed equipment cannot be a host.');
        }
        if ((int) $host->organization_id !== (int) $cluster->organization_id) {
            throw new Conflict('A host is equipment of the cluster\'s own client.');
        }
        Hosts::check($host, $cluster->organization_id, $host->type?->key, $host->specs, $cluster->getKey(), true);

        return DB::transaction(function () use ($host, $cluster) {
            $host->update(['cluster_id' => $cluster->getKey()]);
            Hosts::adopt($host);

            return $host;
        });
    }

    /** Takes a host out of its cluster; refused while the cluster's virtual machines run on it. */
    public function removeHost(?Actor $actor, Asset $host): Asset
    {
        Authorize::to($actor, 'network.manage');
        Hosts::check($host, $host->organization_id, $host->type?->key, $host->specs, null, true);

        $host->update(['cluster_id' => null]);

        return $host;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Cluster $cluster, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new Cluster)->getFillable()));
        $organizationId = NetworkForms::organizationId($cluster?->organization_id);
        $sometimes = $cluster === null ? [] : ['sometimes'];

        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:120', Rule::unique('clusters', 'name')->where('organization_id', $organizationId)->ignore($cluster?->getKey())],
            'platform' => [...$sometimes, 'required', Rule::in(array_keys(Cluster::PLATFORMS))],
            'location_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Location::withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $organizationId)->whereKey($value)->exists() || $fail('Pick one of this client\'s locations.')],
            'management_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], ['name.unique' => 'This client already has a cluster with that name.'], ['location_id' => 'location', 'management_url' => 'management address'])->validate();

        return $data;
    }
}
