<?php

namespace App\Virtualization;

use App\Assets\TypeSpecs;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\VirtualMachine;
use App\Tenancy\OrganizationScope;
use Illuminate\Validation\ValidationException;

/**
 * What makes equipment a host for virtual machines, and the rules for its cluster: a server or storage with a
 * hypervisor is a host, only a host joins a cluster, and a host keeps its hypervisor and its cluster while virtual
 * machines depend on them. Shared by the equipment form and a cluster's Add host.
 */
final class Hosts
{
    /**
     * @param  Asset|null  $asset  null on an add
     * @param  bool  $clusterGiven  whether the write names the cluster (the error goes on it, otherwise on the hypervisor)
     */
    public static function check(?Asset $asset, int $organizationId, ?string $typeKey, ?array $specs, ?int $clusterId, bool $clusterGiven): void
    {
        $hypervisor = in_array($typeKey, TypeSpecs::HOST_TYPES, true) && filled($specs['hypervisor'] ?? null);

        if ($clusterId !== null && (int) $clusterId !== (int) $asset?->cluster_id) {
            $cluster = Cluster::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($clusterId)->first();
            if ($cluster === null) {
                throw ValidationException::withMessages(['cluster_id' => 'Pick one of this client\'s clusters.']);
            }
            if ($cluster->isArchived()) {
                throw ValidationException::withMessages(['cluster_id' => "{$cluster->name} is archived."]);
            }
        }
        if ($clusterId !== null && ! $hypervisor) {
            throw ValidationException::withMessages([$clusterGiven ? 'cluster_id' : 'specs.hypervisor' => $clusterGiven
                ? 'Only a server or storage with a hypervisor joins a cluster.'
                : 'It is a host in a cluster. Take it out of the cluster first.']);
        }
        if ($asset === null) {
            return;
        }

        $guests = VirtualMachine::withoutGlobalScope(OrganizationScope::class)->active()->where('host_asset_id', $asset->getKey())->orderBy('name')->get();
        if ($guests->isEmpty()) {
            return;
        }
        if (! $hypervisor) {
            throw ValidationException::withMessages(['specs.hypervisor' => 'It holds virtual machines ('.self::names($guests).'). Move them to another host first.']);
        }
        $stranded = $guests->filter(fn (VirtualMachine $vm) => $vm->cluster_id !== null && (int) $vm->cluster_id !== (int) $clusterId);
        if ($stranded->isNotEmpty()) {
            throw ValidationException::withMessages(['cluster_id' => 'Its virtual machines ('.self::names($stranded).') belong to its cluster. Move them to another host first.']);
        }
    }

    /** Once a standalone host joins a cluster, the virtual machines on it belong to that cluster too. */
    public static function adopt(Asset $asset): void
    {
        if ($asset->cluster_id === null) {
            return;
        }
        VirtualMachine::withoutGlobalScope(OrganizationScope::class)->where('host_asset_id', $asset->getKey())->whereNull('cluster_id')->get()
            ->each(fn (VirtualMachine $vm) => $vm->update(['cluster_id' => $asset->cluster_id]));
    }

    /** @param  iterable<VirtualMachine>  $machines */
    private static function names(iterable $machines): string
    {
        return collect($machines)->take(5)->pluck('name')->join(', ').(collect($machines)->count() > 5 ? ' and more' : '');
    }
}
