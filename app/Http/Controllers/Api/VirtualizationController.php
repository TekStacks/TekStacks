<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ClusterResource;
use App\Http\Resources\VirtualMachineResource;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\Location;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Support\PublicIds;
use App\Virtualization\Clusters;
use App\Virtualization\VirtualMachines;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Clusters and virtual machines: records of their own, never equipment, on every
 * plan. Read with network.view, written with network.manage, through the classes the screens use with the token as the
 * actor. A host is equipment: a server or storage with specs.hypervisor, in a cluster through the equipment's own
 * `cluster`. Nothing is deleted: a cluster is archived, a virtual machine decommissioned.
 *
 * @group Infrastructure
 *
 * @subgroup Clusters and virtual machines
 *
 * @subgroupDescription Clusters of hypervisor hosts and the virtual machines and virtual appliances on them. Read with network.view, written with network.manage, on every plan.
 */
class VirtualizationController extends ApiController
{
    private const CLUSTER = ['name' => 'name', 'platform' => 'platform', 'management_url' => 'management_url', 'notes' => 'notes'];

    private const MACHINE = ['kind' => 'kind', 'name' => 'name', 'hostname' => 'hostname', 'status' => 'status', 'os' => 'os', 'os_version' => 'os_version',
        'vcpus' => 'vcpus', 'memory_gb' => 'memory_gb', 'disks' => 'disks', 'notes' => 'notes', 'custom' => 'custom', 'addresses' => 'addresses'];

    private const MACHINE_REFERENCES = ['cluster' => ['cluster_id', Cluster::class], 'host' => ['host_asset_id', Asset::class], 'vendor' => ['vendor_id', Vendor::class]];

    /**
     * List clusters
     *
     * Current ones by default. Needs `network.view`.
     *
     * @queryParam search string Name. No-example
     * @queryParam platform string vsphere, ahv, proxmox, hyperv, xcpng or other. No-example
     * @queryParam location string A location's id. No-example
     * @queryParam archived string false (the default), true or all. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\ClusterResource
     */
    public function clusters(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'search' => ['sometimes', 'string', 'max:100'], 'platform' => ['sometimes', Rule::in(array_keys(Cluster::PLATFORMS))],
            'location' => ['sometimes', 'string'], 'archived' => ['sometimes', Rule::in(['true', 'false', 'all'])],
        ]);
        $query = Cluster::query()
            ->when($request->filled('search'), fn (Builder $q) => $q->where('name', 'like', ReferenceController::like($request->query('search'))))
            ->when($request->filled('platform'), fn (Builder $q) => $q->where('platform', $request->query('platform')))
            ->when($request->filled('location'), fn (Builder $q) => $q->where('location_id', PublicIds::key(Location::class, $request->query('location')) ?? 0))
            ->when($request->query('archived', 'false') === 'true', fn (Builder $q) => $q->whereNotNull('archived_at'))
            ->when($request->query('archived', 'false') === 'false', fn (Builder $q) => $q->whereNull('archived_at'));

        return $this->list($request, $query, ClusterResource::class);
    }

    /**
     * Get a cluster
     *
     * With its hosts. Needs `network.view`.
     *
     * @apiResource App\Http\Resources\ClusterResource
     */
    public function cluster(Request $request, string $cluster): JsonResponse
    {
        return $this->one($request, $this->find(Cluster::class, $cluster), ClusterResource::class);
    }

    /**
     * Add a cluster
     *
     * Its hosts join through each piece of equipment's `cluster`. Needs `network.manage`.
     *
     * @bodyParam name string required Unique in the client. Example: Main cluster
     * @bodyParam platform string required vsphere, ahv, proxmox, hyperv, xcpng or other. Example: vsphere
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam management_url string vCenter, Prism or the Proxmox web UI. Example: https://vcenter.example.com
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\ClusterResource
     */
    public function storeCluster(Request $request, Clusters $clusters): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::CLUSTER), 'location']);
        $this->requireClient();
        $references = ['location' => ['location_id', Location::class]];
        $cluster = $this->named(self::apiNames(self::CLUSTER, $references), fn () => $clusters->add($this->token($request), $this->translate($this->texts($body, ['location']), self::CLUSTER, $references)));

        return $this->one($request, $cluster->fresh(), ClusterResource::class, status: 201);
    }

    /**
     * Edit a cluster
     *
     * Only the fields sent change. Needs `network.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam platform string No-example
     * @bodyParam location string A location's id, or null. No-example
     * @bodyParam management_url string No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\ClusterResource
     */
    public function updateCluster(Request $request, string $cluster, Clusters $clusters): JsonResponse
    {
        $cluster = $this->find(Cluster::class, $cluster);
        $this->workIn($cluster);
        $body = $this->body($request, [...array_keys(self::CLUSTER), 'location']);
        $references = ['location' => ['location_id', Location::class]];
        $this->named(self::apiNames(self::CLUSTER, $references), fn () => $clusters->save($this->token($request), $cluster, $this->translate($this->texts($body, ['location']), self::CLUSTER, $references)));

        return $this->one($request, $cluster->fresh(), ClusterResource::class);
    }

    /**
     * Archive a cluster
     *
     * It stops being offered; its hosts and virtual machines keep it. Needs `network.manage`.
     *
     * @apiResource App\Http\Resources\ClusterResource
     */
    public function archiveCluster(Request $request, string $cluster, Clusters $clusters): JsonResponse
    {
        return $this->archive($request, $cluster, $clusters, true);
    }

    /**
     * Unarchive a cluster
     *
     * Needs `network.manage`.
     *
     * @apiResource App\Http\Resources\ClusterResource
     */
    public function unarchiveCluster(Request $request, string $cluster, Clusters $clusters): JsonResponse
    {
        return $this->archive($request, $cluster, $clusters, false);
    }

    /**
     * List virtual machines
     *
     * Active and inactive ones by default. Needs `network.view`.
     *
     * @queryParam search string Name, hostname or operating system. No-example
     * @queryParam status string active, inactive, decommissioned or all. No-example
     * @queryParam kind string vm or appliance. No-example
     * @queryParam cluster string A cluster's id. No-example
     * @queryParam host string A host's id (equipment). No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\VirtualMachineResource
     */
    public function machines(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'search' => ['sometimes', 'string', 'max:100'], 'status' => ['sometimes', Rule::in([...array_keys(VirtualMachine::STATUSES), 'all'])],
            'kind' => ['sometimes', Rule::in(array_keys(VirtualMachine::KINDS))], 'cluster' => ['sometimes', 'string'], 'host' => ['sometimes', 'string'],
        ]);
        $status = $request->query('status');
        $query = VirtualMachine::query()
            ->when($status === null, fn (Builder $q) => $q->active())
            ->when($status !== null && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')))
            ->when($request->filled('cluster'), fn (Builder $q) => $q->where('cluster_id', PublicIds::key(Cluster::class, $request->query('cluster')) ?? 0))
            ->when($request->filled('host'), fn (Builder $q) => $q->where('host_asset_id', PublicIds::key(Asset::class, $request->query('host')) ?? 0))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $like = ReferenceController::like($request->query('search'));
                $q->where(fn (Builder $m) => $m->where('name', 'like', $like)->orWhere('hostname', 'like', $like)->orWhere('os', 'like', $like));
            });

        return $this->list($request, $query, VirtualMachineResource::class);
    }

    /**
     * Get a virtual machine
     *
     * Needs `network.view`.
     *
     * @apiResource App\Http\Resources\VirtualMachineResource
     */
    public function machine(Request $request, string $machine): JsonResponse
    {
        return $this->one($request, $this->find(VirtualMachine::class, $machine), VirtualMachineResource::class);
    }

    /**
     * Add a virtual machine
     *
     * A virtual machine or virtual appliance, in a cluster or on a standalone host. Naming only a host that is in a
     * cluster puts it in that cluster; naming both, the host has to be one of the cluster's. Addresses are recorded in
     * the client's subnet that holds each, which needs the plan's Network documentation. Needs `network.manage`.
     *
     * @bodyParam kind string vm (the default) or appliance. Example: vm
     * @bodyParam name string required As the hypervisor lists it. Example: FS-02
     * @bodyParam hostname string Example: fs02.corp.example.com
     * @bodyParam status string active (the default) or inactive: a status you record, not a power state. No-example
     * @bodyParam cluster string A cluster's id. Required without host. Example: :cluster
     * @bodyParam host string The host it runs on now, equipment's id; for a standalone host, its host. No-example
     * @bodyParam os string The operating system, or an appliance's product. Example: Windows Server
     * @bodyParam os_version string Example: 2025
     * @bodyParam vendor string An appliance's vendor, a vendor's id. No-example
     * @bodyParam vcpus integer Example: 4
     * @bodyParam memory_gb number Example: 16
     * @bodyParam disks string Example: C: 120 GB, D: 500 GB
     * @bodyParam addresses string[] Addresses to record on it. No-example
     * @bodyParam custom object Custom fields for virtual machines, by key. No-example
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\VirtualMachineResource
     */
    public function storeMachine(Request $request, VirtualMachines $machines): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::MACHINE), ...array_keys(self::MACHINE_REFERENCES)]);
        $this->requireClient();
        $vm = $this->named(self::apiNames(self::MACHINE, self::MACHINE_REFERENCES), fn () => $machines->add($this->token($request), $this->machineData($body)));

        return $this->one($request, $vm->fresh(), VirtualMachineResource::class, status: 201);
    }

    /**
     * Edit a virtual machine
     *
     * Only the fields sent change; a move to another host is kept in its history. Addresses sent are added to the ones
     * it has; release one through its subnet. Setting status active or inactive brings a decommissioned one back. Needs
     * `network.manage`.
     *
     * @bodyParam kind string No-example
     * @bodyParam name string No-example
     * @bodyParam hostname string No-example
     * @bodyParam status string active or inactive. No-example
     * @bodyParam cluster string A cluster's id, or null for a standalone host. No-example
     * @bodyParam host string Equipment's id. No-example
     * @bodyParam os string No-example
     * @bodyParam os_version string No-example
     * @bodyParam vendor string No-example
     * @bodyParam vcpus integer No-example
     * @bodyParam memory_gb number No-example
     * @bodyParam disks string No-example
     * @bodyParam addresses string[] Addresses to add. No-example
     * @bodyParam custom object No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\VirtualMachineResource
     */
    public function updateMachine(Request $request, string $machine, VirtualMachines $machines): JsonResponse
    {
        $vm = $this->find(VirtualMachine::class, $machine);
        $this->workIn($vm);
        $body = $this->body($request, [...array_keys(self::MACHINE), ...array_keys(self::MACHINE_REFERENCES)]);
        $this->named(self::apiNames(self::MACHINE, self::MACHINE_REFERENCES), fn () => $machines->save($this->token($request), $vm, $this->machineData($body)));

        return $this->one($request, $vm->fresh(), VirtualMachineResource::class);
    }

    /**
     * Decommission a virtual machine
     *
     * It is kept with its history, cluster and host, and left out of lists by default. Needs `network.manage`.
     *
     * @bodyParam release_addresses boolean Also free its addresses in their subnets. No-example
     *
     * @apiResource App\Http\Resources\VirtualMachineResource
     */
    public function decommission(Request $request, string $machine, VirtualMachines $machines): JsonResponse
    {
        $vm = $this->find(VirtualMachine::class, $machine);
        $this->workIn($vm);
        $body = $this->body($request, ['release_addresses']);
        Validator::make($body, ['release_addresses' => ['sometimes', 'boolean']])->validate();
        $machines->decommission($this->token($request), $vm, (bool) ($body['release_addresses'] ?? false));

        return $this->one($request, $vm->fresh(), VirtualMachineResource::class);
    }

    private function archive(Request $request, string $cluster, Clusters $clusters, bool $archived): JsonResponse
    {
        $cluster = $this->find(Cluster::class, $cluster);
        $this->workIn($cluster);
        $this->body($request, []);
        $clusters->archive($this->token($request), $cluster, $archived);

        return $this->one($request, $cluster->fresh(), ClusterResource::class);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function machineData(array $body): array
    {
        Validator::make($body, [
            'cluster' => ['nullable', 'string'], 'host' => ['nullable', 'string'], 'vendor' => ['nullable', 'string'],
            'addresses' => ['sometimes', 'array'], 'custom' => ['sometimes', 'nullable', 'array'],
        ])->validate();

        return $this->translate($body, self::MACHINE, self::MACHINE_REFERENCES);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function texts(array $body, array $fields): array
    {
        Validator::make($body, array_fill_keys($fields, ['nullable', 'string']))->validate();

        return $body;
    }
}
