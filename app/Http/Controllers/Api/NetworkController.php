<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CircuitResource;
use App\Http\Resources\IpAddressResource;
use App\Http\Resources\IpRangeResource;
use App\Http\Resources\PowerCircuitResource;
use App\Http\Resources\PrivateNetworkResource;
use App\Http\Resources\PublishedServiceResource;
use App\Http\Resources\RoomResource;
use App\Http\Resources\SubnetResource;
use App\Http\Resources\VlanResource;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\IpAddress;
use App\Models\IpRange;
use App\Models\Location;
use App\Models\PowerCircuit;
use App\Models\PrivateNetwork;
use App\Models\PublishedService;
use App\Models\Room;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Network\Circuits;
use App\Network\Power;
use App\Network\PrivateNetworks;
use App\Network\PublishedServices;
use App\Network\Rooms;
use App\Network\Subnets;
use App\Network\Vlans;
use App\Support\PublicIds;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The Infrastructure stack's network records: VLANs, subnets with their named ranges and recorded
 * addresses, circuits, private networks, rooms and power circuits. Read with network.view, written with
 * network.manage, through the classes the screens use with the token as the actor. Releasing an address is the only way
 * one goes.
 * Racks are RackController; ports, LAGs, cables and power feeds are PortController.
 *
 * @group Infrastructure
 * Network records, racks, ports and cables, and the clusters and virtual machines on your servers. Read with network.view, written with network.manage.
 *
 * @subgroup Network
 *
 * @subgroupDescription VLANs, subnets with their named ranges and recorded addresses, circuits, private networks, rooms and power circuits.
 */
class NetworkController extends ApiController
{
    private const VLAN = ['number' => 'number', 'name' => 'name', 'description' => 'description'];

    private const SUBNET = ['network' => 'network', 'name' => 'name', 'gateway' => 'gateway', 'dns_servers' => 'dns_servers', 'dhcp_start' => 'dhcp_start',
        'dhcp_end' => 'dhcp_end', 'description' => 'description'];

    private const RANGE = ['name' => 'name', 'start' => 'start_address', 'end' => 'end_address', 'note' => 'note'];

    private const ADDRESS = ['address' => 'address', 'kind' => 'kind', 'holder' => 'holder', 'hostname' => 'hostname', 'note' => 'note'];

    private const CIRCUIT = ['circuit_id' => 'circuit_id', 'secondary_circuit_id' => 'secondary_circuit_id', 'owned' => 'owned', 'kind' => 'kind',
        'internet_service' => 'internet_service', 'speed' => 'speed',
        'status' => 'status', 'support_phone' => 'support_phone', 'account_number' => 'account_number', 'billing_account_number' => 'billing_account_number',
        'internal_account_number' => 'internal_account_number', 'monthly_cost' => 'monthly_cost', 'planned_install_on' => 'planned_install_on',
        'installed_on' => 'installed_on', 'disconnected_on' => 'disconnected_on', 'notes' => 'notes'];

    /** What a circuit's body names by public id: each one's column and model. */
    private const CIRCUIT_REFERENCES = ['vendor' => ['vendor_id', Vendor::class], 'private_network' => ['private_network_id', PrivateNetwork::class],
        'subnet' => ['subnet_id', Subnet::class], 'upstream' => ['upstream_circuit_id', Circuit::class], 'replaces' => ['replaces_circuit_id', Circuit::class]];

    private const CELLULAR = ['line_number' => 'line_number', 'imei' => 'imei', 'sim_iccid' => 'sim_iccid'];

    private const PRIVATE_NETWORK = ['name' => 'name', 'kind' => 'kind', 'notes' => 'notes'];

    private const SERVICE = ['name' => 'name', 'kind' => 'kind', 'external_address' => 'external_address', 'internal_address' => 'internal_address',
        'ports' => 'ports', 'notes' => 'notes'];

    private const ROOM = ['name' => 'name', 'floor' => 'floor', 'notes' => 'notes'];

    private const POWER_CIRCUIT = ['name' => 'name', 'panel' => 'panel', 'breaker' => 'breaker', 'voltage' => 'voltage', 'amps' => 'amps',
        'receptacle' => 'receptacle', 'note' => 'note'];

    /**
     * List VLANs
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam location string Example: :location
     * @queryParam search string Matches the name or number. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\VlanResource
     */
    public function vlans(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['location' => ['sometimes', 'string'], 'search' => ['sometimes', 'string', 'max:100']]);
        $query = Vlan::query();
        $this->byLocation($request, $query);
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('number', $request->query('search')));
        }

        return $this->list($request, $query, VlanResource::class);
    }

    /**
     * Get a VLAN
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\VlanResource
     */
    public function vlan(Request $request, string $vlan): JsonResponse
    {
        return $this->one($request, $this->find(Vlan::class, $vlan), VlanResource::class);
    }

    /**
     * Add a VLAN
     *
     * A number is used once per location, and a VLAN at every location uses its number alone. Needs `network.manage`
     * and the plan's Network documentation.
     *
     * @bodyParam number integer required 1 to 4094. Example: 30
     * @bodyParam name string required Example: Guest Wi-Fi
     * @bodyParam locations string[] Location ids, where it is. None means every location. Example: [":location"]
     * @bodyParam description string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\VlanResource
     */
    public function storeVlan(Request $request, Vlans $vlans): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::VLAN), 'locations']);
        $this->requireClient();
        $data = [...$this->translate($body, self::VLAN), ...$this->locations($body)];
        $vlan = $this->named([...self::apiNames(self::VLAN), 'location_ids' => 'locations'], fn () => $vlans->add($this->token($request), $data));

        return $this->one($request, $vlan->fresh(), VlanResource::class, status: 201);
    }

    /**
     * Edit a VLAN
     *
     * Only the fields sent change. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam number integer No-example
     * @bodyParam name string No-example
     * @bodyParam locations string[] Location ids, replacing its locations. Its subnets move with it. Example: [":location"]
     * @bodyParam description string No-example
     *
     * @apiResource App\Http\Resources\VlanResource
     */
    public function updateVlan(Request $request, string $vlan, Vlans $vlans): JsonResponse
    {
        $vlan = $this->find(Vlan::class, $vlan);
        $this->workIn($vlan);
        $body = $this->body($request, [...array_keys(self::VLAN), 'locations']);
        $data = [...$this->translate($body, self::VLAN), ...$this->locations($body)];
        $this->named([...self::apiNames(self::VLAN), 'location_ids' => 'locations'], fn () => $vlans->save($this->token($request), $vlan, $data));

        return $this->one($request, $vlan->fresh(), VlanResource::class);
    }

    /**
     * List subnets
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam location string Example: :location
     * @queryParam vlan string No-example
     * @queryParam search string Matches the network or name. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\SubnetResource
     */
    public function subnets(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['location' => ['sometimes', 'string'], 'vlan' => ['sometimes', 'string'], 'search' => ['sometimes', 'string', 'max:100']]);
        $query = Subnet::query();
        $this->byLocation($request, $query);
        if ($request->filled('vlan')) {
            $query->where('vlan_id', PublicIds::key(Vlan::class, $request->query('vlan')) ?? 0);
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('network', 'like', $like));
        }

        return $this->list($request, $query, SubnetResource::class);
    }

    /**
     * Get a subnet
     *
     * parent is the smallest subnet it sits inside. Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\SubnetResource
     */
    public function subnet(Request $request, string $subnet): JsonResponse
    {
        return $this->one($request, $this->find(Subnet::class, $subnet), SubnetResource::class);
    }

    /**
     * Add a subnet
     *
     * The same network at one of the same locations is refused. A subnet on a VLAN is at the VLAN's locations and takes
     * none of its own. parent adds it inside another subnet, in that subnet's client.
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam network string required CIDR. Example: 10.20.30.0/24
     * @bodyParam name string required Example: Office LAN
     * @bodyParam vlan string A VLAN's id. No-example
     * @bodyParam locations string[] Location ids, without a VLAN. None means every location. Example: [":location"]
     * @bodyParam gateway string Example: 10.20.30.1
     * @bodyParam dns_servers string No-example
     * @bodyParam dhcp_start string No-example
     * @bodyParam dhcp_end string No-example
     * @bodyParam description string No-example
     * @bodyParam parent string A subnet's id. No-example
     * @bodyParam circuit string The circuit it is the IP block of, a circuit's id. No-example
     * @bodyParam client string The client, for a token for all clients and no parent. Example: :client
     *
     * @apiResource 201 App\Http\Resources\SubnetResource
     */
    public function storeSubnet(Request $request, Subnets $subnets): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::SUBNET), 'locations', 'vlan', 'parent', 'circuit']);
        $parent = $this->resolve(Subnet::class, $this->texts($body, ['parent'])['parent'] ?? null, 'parent');
        $parent === null ? $this->requireClient() : $this->workIn($parent);
        $references = ['vlan' => ['vlan_id', Vlan::class], 'circuit' => ['circuit_id', Circuit::class]];
        $data = [...$this->translate($this->texts($body, ['vlan', 'circuit']), self::SUBNET, $references), ...$this->locations($body)];
        $subnet = $this->named([...self::apiNames(self::SUBNET, $references), 'location_ids' => 'locations'], fn () => $subnets->add($this->token($request), $data, $parent));

        return $this->one($request, $subnet->fresh(), SubnetResource::class, status: 201);
    }

    /**
     * Edit a subnet
     *
     * Only the fields sent change. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam network string No-example
     * @bodyParam name string No-example
     * @bodyParam vlan string A VLAN's id. No-example
     * @bodyParam locations string[] Location ids, replacing its own, without a VLAN. Setting a VLAN drops its own. Example: [":location"]
     * @bodyParam gateway string Example: 10.20.30.1
     * @bodyParam dns_servers string No-example
     * @bodyParam dhcp_start string No-example
     * @bodyParam dhcp_end string No-example
     * @bodyParam description string No-example
     * @bodyParam circuit string The circuit it is the IP block of, a circuit's id, or null for none. No-example
     *
     * @apiResource App\Http\Resources\SubnetResource
     */
    public function updateSubnet(Request $request, string $subnet, Subnets $subnets): JsonResponse
    {
        $subnet = $this->find(Subnet::class, $subnet);
        $this->workIn($subnet);
        $body = $this->body($request, [...array_keys(self::SUBNET), 'locations', 'vlan', 'circuit']);
        $references = ['vlan' => ['vlan_id', Vlan::class], 'circuit' => ['circuit_id', Circuit::class]];
        $data = [...$this->translate($this->texts($body, ['vlan', 'circuit']), self::SUBNET, $references), ...$this->locations($body)];
        $this->named([...self::apiNames(self::SUBNET, $references), 'location_ids' => 'locations'], fn () => $subnets->save($this->token($request), $subnet, $data));

        return $this->one($request, $subnet->fresh(), SubnetResource::class);
    }

    /**
     * List its named ranges
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\IpRangeResource
     */
    public function ranges(Request $request, string $subnet): JsonResponse
    {
        $subnet = $this->find(Subnet::class, $subnet);

        return $this->list($request, IpRange::query()->where('subnet_id', $subnet->getKey()), IpRangeResource::class);
    }

    /**
     * Get a named range
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\IpRangeResource
     *
     * @response {"data":{"id":"ipr_Wm3Kq8RtZp","object":"ip_range","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"subnet":{"id":"sub_Tq2Wm7RkZx","name":"10.20.30.0/24 Office LAN"},"name":"Printers","start":"10.20.30.100","end":"10.20.30.120","note":null,"created_at":"2026-10-16T14:03:00Z","updated_at":"2026-10-16T14:03:00Z"}}
     */
    public function range(Request $request, string $subnet, string $range): JsonResponse
    {
        return $this->one($request, $this->childOf(IpRange::class, $subnet, $range), IpRangeResource::class);
    }

    /**
     * Add a named range
     *
     * Inside the subnet, not overlapping another range. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string required Example: Printers
     * @bodyParam start string required Example: 10.20.30.100
     * @bodyParam end string required Example: 10.20.30.120
     * @bodyParam note string No-example
     *
     * @apiResource 201 App\Http\Resources\IpRangeResource
     *
     * @response 201 {"data":{"id":"ipr_Wm3Kq8RtZp","object":"ip_range","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"subnet":{"id":"sub_Tq2Wm7RkZx","name":"10.20.30.0/24 Office LAN"},"name":"Printers","start":"10.20.30.100","end":"10.20.30.120","note":null,"created_at":"2026-10-16T14:03:00Z","updated_at":"2026-10-16T14:03:00Z"}}
     */
    public function storeRange(Request $request, string $subnet, Subnets $subnets): JsonResponse
    {
        $subnet = $this->find(Subnet::class, $subnet);
        $this->workIn($subnet);
        $body = $this->body($request, array_keys(self::RANGE));
        $range = $this->named(self::apiNames(self::RANGE), fn () => $subnets->addRange($this->token($request), $subnet, $this->translate($body, self::RANGE)));

        return $this->one($request, $range->fresh(), IpRangeResource::class, status: 201);
    }

    /**
     * Edit a named range
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam start string No-example
     * @bodyParam end string No-example
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\IpRangeResource
     *
     * @response {"data":{"id":"ipr_Wm3Kq8RtZp","object":"ip_range","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"subnet":{"id":"sub_Tq2Wm7RkZx","name":"10.20.30.0/24 Office LAN"},"name":"Printers","start":"10.20.30.100","end":"10.20.30.120","note":null,"created_at":"2026-10-16T14:03:00Z","updated_at":"2026-10-16T14:03:00Z"}}
     */
    public function updateRange(Request $request, string $subnet, string $range, Subnets $subnets): JsonResponse
    {
        $range = $this->childOf(IpRange::class, $subnet, $range);
        $this->workIn($range);
        $body = $this->body($request, array_keys(self::RANGE));
        $this->named(self::apiNames(self::RANGE), fn () => $subnets->saveRange($this->token($request), $range, $this->translate($body, self::RANGE)));

        return $this->one($request, $range->fresh(), IpRangeResource::class);
    }

    /**
     * List its recorded addresses
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam kind string static, reserved or dhcp. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\IpAddressResource
     */
    public function addresses(Request $request, string $subnet): JsonResponse
    {
        $subnet = $this->find(Subnet::class, $subnet);
        $this->validateQuery($request, ['kind' => ['sometimes', Rule::in(array_keys(IpAddress::KINDS))]]);
        $query = IpAddress::query()->where('subnet_id', $subnet->getKey())->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')));

        return $this->list($request, $query, IpAddressResource::class);
    }

    /**
     * Get a recorded address
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\IpAddressResource
     */
    public function address(Request $request, string $subnet, string $address): JsonResponse
    {
        return $this->one($request, $this->childOf(IpAddress::class, $subnet, $address), IpAddressResource::class);
    }

    /**
     * Record an address
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam address string required Inside the subnet, not yet recorded. Example: 10.20.30.40
     * @bodyParam kind string required static, reserved or dhcp. Example: static
     * @bodyParam equipment string Equipment's id. No-example
     * @bodyParam virtual_machine string A virtual machine's id, instead of equipment. No-example
     * @bodyParam holder string What holds it, when it is not equipment or a virtual machine. No-example
     * @bodyParam hostname string Example: sit-pr01
     * @bodyParam note string No-example
     *
     * @apiResource 201 App\Http\Resources\IpAddressResource
     */
    public function storeAddress(Request $request, string $subnet, Subnets $subnets): JsonResponse
    {
        $subnet = $this->find(Subnet::class, $subnet);
        $this->workIn($subnet);
        $body = $this->body($request, [...array_keys(self::ADDRESS), 'equipment', 'virtual_machine']);
        $references = ['equipment' => ['asset_id', Asset::class], 'virtual_machine' => ['virtual_machine_id', VirtualMachine::class]];
        $ip = $this->named(self::apiNames(self::ADDRESS, $references), fn () => $subnets->addAddress($this->token($request), $subnet, $this->translate($this->texts($body, ['equipment', 'virtual_machine']), self::ADDRESS, $references)));

        return $this->one($request, $ip->fresh(), IpAddressResource::class, status: 201);
    }

    /**
     * Edit a recorded address
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam address string No-example
     * @bodyParam kind string No-example
     * @bodyParam equipment string Equipment's id. No-example
     * @bodyParam virtual_machine string A virtual machine's id, instead of equipment. No-example
     * @bodyParam holder string What holds it, when it is not equipment or a virtual machine. No-example
     * @bodyParam hostname string Example: sit-pr01
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\IpAddressResource
     */
    public function updateAddress(Request $request, string $subnet, string $address, Subnets $subnets): JsonResponse
    {
        $ip = $this->childOf(IpAddress::class, $subnet, $address);
        $this->workIn($ip);
        $body = $this->body($request, [...array_keys(self::ADDRESS), 'equipment', 'virtual_machine']);
        $references = ['equipment' => ['asset_id', Asset::class], 'virtual_machine' => ['virtual_machine_id', VirtualMachine::class]];
        $this->named(self::apiNames(self::ADDRESS, $references), fn () => $subnets->saveAddress($this->token($request), $ip, $this->translate($this->texts($body, ['equipment', 'virtual_machine']), self::ADDRESS, $references)));

        return $this->one($request, $ip->fresh(), IpAddressResource::class);
    }

    /**
     * Release an address
     *
     * It is free in its subnet again. Answers with the subnet. Needs `network.manage` and the plan's Network
     * documentation.
     *
     * @apiResource App\Http\Resources\SubnetResource
     */
    public function releaseAddress(Request $request, string $subnet, string $address, Subnets $subnets): JsonResponse
    {
        $ip = $this->childOf(IpAddress::class, $subnet, $address);
        $this->workIn($ip);
        $this->body($request, []);
        $subnets->deleteAddress($this->token($request), $ip);

        return $this->one($request, Subnet::findOrFail($ip->subnet_id), SubnetResource::class);
    }

    /**
     * List circuits
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam status string active, planned or disconnected. No-example
     * @queryParam kind string internet, mpls, vpls, p2p, dark_fiber, cellular or other. No-example
     * @queryParam location string Either end's location. No-example
     * @queryParam search string Matches the circuit id, account number or provider. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\CircuitResource
     */
    public function circuits(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'status' => ['sometimes', Rule::in(array_keys(Circuit::STATUSES))], 'kind' => ['sometimes', Rule::in(array_keys(Circuit::KINDS))],
            'location' => ['sometimes', 'string'], 'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = Circuit::query()->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->query('status')))
            ->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')));
        if ($request->filled('location')) {
            $query->withEndAt(PublicIds::key(Location::class, $request->query('location')) ?? 0);
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('circuit_id', 'like', $like)->orWhere('account_number', 'like', $like)
                ->orWhereHas('vendor', fn (Builder $v) => $v->where('name', 'like', $like)));
        }

        return $this->list($request, $query, CircuitResource::class);
    }

    /**
     * Get a circuit
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\CircuitResource
     */
    public function circuit(Request $request, string $circuit): JsonResponse
    {
        return $this->one($request, $this->find(Circuit::class, $circuit), CircuitResource::class);
    }

    /**
     * Add a circuit
     *
     * Its kind says which ends it needs: `internet` its location, on `a` or `z`; `p2p` and `dark_fiber` both ends;
     * `mpls`, `vpls` and `other` the A end; `cellular` none. An end is given by a location, or by equipment that is at one.
     * An `mpls` or `vpls` circuit names a private network or a Z end, not both. Needs `network.manage` and the plan's
     * Network documentation.
     *
     * @bodyParam vendor string The provider, a vendor's id. Required unless the circuit is owned. Example: :vendor
     * @bodyParam owned boolean Whether the company owns it, for p2p and dark_fiber only. An owned circuit has no vendor, support phone, account numbers or monthly cost. No-example
     * @bodyParam kind string required internet, mpls, vpls, p2p, dark_fiber, cellular or other. Example: internet
     * @bodyParam circuit_id string The provider's circuit id. Example: CB-881234
     * @bodyParam internet_service string dedicated or broadband, for an internet circuit only, or null for neither. No-example
     * @bodyParam speed string Example: 1 Gbps
     * @bodyParam secondary_circuit_id string A second reference from the provider, such as a Local ID. No-example
     * @bodyParam cellular object A cellular circuit's line_number, imei and sim_iccid. No-example
     * @bodyParam cellular.line_number string No-example
     * @bodyParam cellular.imei string No-example
     * @bodyParam cellular.sim_iccid string No-example
     * @bodyParam upstream string The circuit it reaches the internet through, a circuit's id, or null for its own. No-example
     * @bodyParam replaces string The circuit it takes over from, a circuit's id, or null for none. No-example
     * @bodyParam billing_account_number string The provider's billing account, when it bills several circuits under one. No-example
     * @bodyParam status string active, planned or disconnected. No-example
     * @bodyParam a object The A end: location and equipment ids.
     * @bodyParam a.location string Example: :location
     * @bodyParam a.equipment string No-example
     * @bodyParam z object The Z end, the same way. No-example
     * @bodyParam private_network string The private network an mpls or vpls circuit runs into, one of its kind, or null for none. No-example
     * @bodyParam subnet string Its IP block: the id of the client's subnet that holds its public addresses. No-example
     * @bodyParam support_phone string Empty uses the provider's Support contact. No-example
     * @bodyParam account_number string The provider's account number. No-example
     * @bodyParam internal_account_number string The company's own reference, such as a cost center. No-example
     * @bodyParam monthly_cost number No-example
     * @bodyParam planned_install_on string When a planned circuit is to be installed, YYYY-MM-DD. No-example
     * @bodyParam installed_on string YYYY-MM-DD. No-example
     * @bodyParam disconnected_on string When a disconnected circuit ended, YYYY-MM-DD. No-example
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\CircuitResource
     */
    public function storeCircuit(Request $request, Circuits $circuits): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::CIRCUIT), ...array_keys(self::CIRCUIT_REFERENCES), 'a', 'z', 'cellular']);
        $this->requireClient();
        $circuit = $this->named($this->circuitNames(), fn () => $circuits->add($this->token($request), $this->circuitData($body)));

        return $this->one($request, $circuit->fresh(), CircuitResource::class, status: 201);
    }

    /**
     * Edit a circuit
     *
     * Only the fields sent change, an end's keys included. The circuit needs the ends of its kind, as when adding one,
     * so an older circuit without one is refused until it is sent. Changing `kind` clears what the new kind does not
     * use: the Z end for `internet` and `cellular`, the `cellular` fields for any other kind, `internet_service` for any
     * but `internet`, `private_network` unless one of the new kind is sent, and `owned` for any but `p2p` and
     * `dark_fiber`. Changing `status` from `disconnected` clears `disconnected_on`. Marking a circuit active leaves the one
     * it replaces as it is. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam vendor string The provider, a vendor's id. No-example
     * @bodyParam owned boolean Whether the company owns it, for p2p and dark_fiber only. true clears the vendor, support phone, account numbers and monthly cost. No-example
     * @bodyParam kind string internet, mpls, vpls, p2p, dark_fiber, cellular or other. No-example
     * @bodyParam circuit_id string The provider's circuit id. Example: CB-881234
     * @bodyParam internet_service string dedicated or broadband, for an internet circuit only, or null for neither. No-example
     * @bodyParam speed string Example: 1 Gbps
     * @bodyParam secondary_circuit_id string A second reference from the provider, such as a Local ID. No-example
     * @bodyParam cellular object A cellular circuit's line_number, imei and sim_iccid. No-example
     * @bodyParam cellular.line_number string No-example
     * @bodyParam cellular.imei string No-example
     * @bodyParam cellular.sim_iccid string No-example
     * @bodyParam upstream string The circuit it reaches the internet through, a circuit's id, or null for its own. No-example
     * @bodyParam replaces string The circuit it takes over from, a circuit's id, or null for none. No-example
     * @bodyParam billing_account_number string The provider's billing account, when it bills several circuits under one. No-example
     * @bodyParam status string active, planned or disconnected. No-example
     * @bodyParam a object The A end: location and equipment ids.
     * @bodyParam a.location string Example: :location
     * @bodyParam a.equipment string No-example
     * @bodyParam z object The Z end, the same way. No-example
     * @bodyParam private_network string The private network an mpls or vpls circuit runs into, one of its kind, or null for none. No-example
     * @bodyParam subnet string Its IP block: the id of the client's subnet that holds its public addresses. No-example
     * @bodyParam support_phone string Empty uses the provider's Support contact. No-example
     * @bodyParam account_number string The provider's account number. No-example
     * @bodyParam internal_account_number string The company's own reference, such as a cost center. No-example
     * @bodyParam monthly_cost number No-example
     * @bodyParam planned_install_on string When a planned circuit is to be installed, YYYY-MM-DD. No-example
     * @bodyParam installed_on string YYYY-MM-DD. No-example
     * @bodyParam disconnected_on string When a disconnected circuit ended, YYYY-MM-DD. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\CircuitResource
     */
    public function updateCircuit(Request $request, string $circuit, Circuits $circuits): JsonResponse
    {
        $circuit = $this->find(Circuit::class, $circuit);
        $this->workIn($circuit);
        $body = $this->body($request, [...array_keys(self::CIRCUIT), ...array_keys(self::CIRCUIT_REFERENCES), 'a', 'z', 'cellular']);
        $this->named($this->circuitNames(), fn () => $circuits->save($this->token($request), $circuit, $this->circuitData($body)));

        return $this->one($request, $circuit->fresh(), CircuitResource::class);
    }

    /**
     * List private networks
     *
     * The MPLS and VPLS networks circuits run into. Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam kind string mpls or vpls. No-example
     * @queryParam search string Matches the name. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\PrivateNetworkResource
     */
    public function privateNetworks(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['kind' => ['sometimes', Rule::in(array_keys(PrivateNetwork::KINDS))], 'search' => ['sometimes', 'string', 'max:100']]);
        $query = PrivateNetwork::query()->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')))
            ->when($request->filled('search'), fn (Builder $q) => $q->where('name', 'like', ReferenceController::like($request->query('search'))));

        return $this->list($request, $query, PrivateNetworkResource::class);
    }

    /**
     * Get a private network
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\PrivateNetworkResource
     *
     * @response {"data":{"id":"pvn_Qm7Tz2KpWx","object":"private_network","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"name":"Summit WAN","kind":"mpls","notes":null,"created_at":"2026-12-30T14:03:00Z","updated_at":"2026-12-30T14:03:00Z"}}
     */
    public function privateNetwork(Request $request, string $privateNetwork): JsonResponse
    {
        return $this->one($request, $this->find(PrivateNetwork::class, $privateNetwork), PrivateNetworkResource::class);
    }

    /**
     * Add a private network
     *
     * A name is used once. Put circuits on it with their `private_network`. Needs `network.manage` and the plan's
     * Network documentation.
     *
     * @bodyParam name string required Example: Summit WAN
     * @bodyParam kind string required mpls or vpls, the kind of the circuits that run into it. Example: mpls
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\PrivateNetworkResource
     *
     * @response 201 {"data":{"id":"pvn_Qm7Tz2KpWx","object":"private_network","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"name":"Summit WAN","kind":"mpls","notes":null,"created_at":"2026-12-30T14:03:00Z","updated_at":"2026-12-30T14:03:00Z"}}
     */
    public function storePrivateNetwork(Request $request, PrivateNetworks $networks): JsonResponse
    {
        $body = $this->body($request, array_keys(self::PRIVATE_NETWORK));
        $this->requireClient();
        $network = $networks->add($this->token($request), $this->translate($body, self::PRIVATE_NETWORK));

        return $this->one($request, $network->fresh(), PrivateNetworkResource::class, status: 201);
    }

    /**
     * Edit a private network
     *
     * Only the fields sent change. Its kind stays as it is while circuits are on it. Needs `network.manage` and the
     * plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam kind string mpls or vpls. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\PrivateNetworkResource
     *
     * @response {"data":{"id":"pvn_Qm7Tz2KpWx","object":"private_network","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"name":"Summit WAN","kind":"mpls","notes":null,"created_at":"2026-12-30T14:03:00Z","updated_at":"2026-12-30T14:03:00Z"}}
     */
    public function updatePrivateNetwork(Request $request, string $privateNetwork, PrivateNetworks $networks): JsonResponse
    {
        $network = $this->find(PrivateNetwork::class, $privateNetwork);
        $this->workIn($network);
        $networks->save($this->token($request), $network, $this->translate($this->body($request, array_keys(self::PRIVATE_NETWORK)), self::PRIVATE_NETWORK));

        return $this->one($request, $network->fresh(), PrivateNetworkResource::class);
    }

    /**
     * List published services
     *
     * What circuits publish: NAT and direct rows, VPN peers and gateways. Needs `network.view` and the plan's Network
     * documentation.
     *
     * @queryParam circuit string On this circuit. No-example
     * @queryParam equipment string Reaching this equipment. No-example
     * @queryParam address string The external or internal address, exactly, such as which external address fronts 192.168.8.195. No-example
     * @queryParam search string Matches the name, ports or either address. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\PublishedServiceResource
     */
    public function publishedServices(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['circuit' => ['sometimes', 'string'], 'equipment' => ['sometimes', 'string'], 'address' => ['sometimes', 'string', 'max:255'],
            'search' => ['sometimes', 'string', 'max:100']]);
        $query = PublishedService::query()
            ->when($request->filled('circuit'), fn (Builder $q) => $q->where('circuit_id', PublicIds::key(Circuit::class, $request->query('circuit')) ?? 0))
            ->when($request->filled('equipment'), fn (Builder $q) => $q->where('asset_id', PublicIds::key(Asset::class, $request->query('equipment')) ?? 0))
            ->when($request->filled('address'), fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('external_address', $request->query('address'))
                ->orWhere('internal_address', $request->query('address'))));
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('ports', 'like', $like)
                ->orWhere('external_address', 'like', $like)->orWhere('internal_address', 'like', $like));
        }

        return $this->list($request, $query, PublishedServiceResource::class);
    }

    /**
     * Get a published service
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\PublishedServiceResource
     */
    public function publishedService(Request $request, string $publishedService): JsonResponse
    {
        return $this->one($request, $this->find(PublishedService::class, $publishedService), PublishedServiceResource::class);
    }

    /**
     * Add a published service
     *
     * On a circuit, in its client; the circuit does not change later. Needs `network.manage` and the plan's Network
     * documentation.
     *
     * @bodyParam circuit string required The circuit, a circuit's id. Example: :circuit
     * @bodyParam name string required The device or service. Example: ADFS
     * @bodyParam kind string required nat, direct, vpn or gateway. Example: nat
     * @bodyParam external_address string In the circuit's IP block, when it has one. Example: 203.0.113.10
     * @bodyParam internal_address string An address or host name, tracked or not. Example: 192.168.8.195
     * @bodyParam ports string As text. Example: TCP 80, 443
     * @bodyParam equipment string The internal host, when it is tracked, an equipment id. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource 201 App\Http\Resources\PublishedServiceResource
     */
    public function storePublishedService(Request $request, PublishedServices $services): JsonResponse
    {
        $body = $this->texts($this->body($request, [...array_keys(self::SERVICE), 'circuit', 'equipment']), ['circuit', 'equipment']);
        Validator::make($body, ['circuit' => ['required', 'string']])->validate();
        $circuit = $this->resolve(Circuit::class, $body['circuit'], 'circuit');
        $this->workIn($circuit);
        $service = $this->named([...array_flip(self::SERVICE), 'asset_id' => 'equipment'],
            fn () => $services->add($this->token($request), $circuit, $this->translate($body, self::SERVICE, ['equipment' => ['asset_id', Asset::class]])));

        return $this->one($request, $service->fresh(), PublishedServiceResource::class, status: 201);
    }

    /**
     * Edit a published service
     *
     * Only the fields sent change. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam kind string nat, direct, vpn or gateway. No-example
     * @bodyParam external_address string No-example
     * @bodyParam internal_address string No-example
     * @bodyParam ports string No-example
     * @bodyParam equipment string An equipment id, or null for none. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\PublishedServiceResource
     */
    public function updatePublishedService(Request $request, string $publishedService, PublishedServices $services): JsonResponse
    {
        $service = $this->find(PublishedService::class, $publishedService);
        $this->workIn($service);
        $body = $this->texts($this->body($request, [...array_keys(self::SERVICE), 'equipment']), ['equipment']);
        $this->named([...array_flip(self::SERVICE), 'asset_id' => 'equipment'],
            fn () => $services->save($this->token($request), $service, $this->translate($body, self::SERVICE, ['equipment' => ['asset_id', Asset::class]])));

        return $this->one($request, $service->fresh(), PublishedServiceResource::class);
    }

    /**
     * List rooms
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam location string Example: :location
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\RoomResource
     */
    public function rooms(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['location' => ['sometimes', 'string']]);
        $query = Room::query();
        $this->byLocation($request, $query);

        return $this->list($request, $query, RoomResource::class);
    }

    /**
     * Get a room
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\RoomResource
     */
    public function room(Request $request, string $room): JsonResponse
    {
        return $this->one($request, $this->find(Room::class, $room), RoomResource::class);
    }

    /**
     * Add a room
     *
     * At a location, in its client; the location does not change later. Needs `network.manage` and the plan's Network
     * documentation.
     *
     * @bodyParam location string required Example: :location
     * @bodyParam name string required Example: Server room
     * @bodyParam floor string No-example
     * @bodyParam notes string No-example
     *
     * @apiResource 201 App\Http\Resources\RoomResource
     */
    public function storeRoom(Request $request, Rooms $rooms): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::ROOM), 'location']);
        Validator::make($body, ['location' => ['required', 'string']])->validate();
        $location = $this->resolve(Location::class, $body['location'], 'location');
        $this->workIn($location);
        $room = $rooms->add($this->token($request), $location, $this->translate($body, self::ROOM));

        return $this->one($request, $room->fresh(), RoomResource::class, status: 201);
    }

    /**
     * Edit a room
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam floor string No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\RoomResource
     */
    public function updateRoom(Request $request, string $room, Rooms $rooms): JsonResponse
    {
        $room = $this->find(Room::class, $room);
        $this->workIn($room);
        $body = $this->body($request, array_keys(self::ROOM));
        $rooms->save($this->token($request), $room, $this->translate($body, self::ROOM));

        return $this->one($request, $room->fresh(), RoomResource::class);
    }

    /**
     * List power circuits
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam room string Example: :room
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\PowerCircuitResource
     */
    public function powerCircuits(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['room' => ['sometimes', 'string']]);
        $query = PowerCircuit::query()->when($request->filled('room'), fn (Builder $q) => $q->where('room_id', PublicIds::key(Room::class, $request->query('room')) ?? 0));

        return $this->list($request, $query, PowerCircuitResource::class);
    }

    /**
     * Get a power circuit
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\PowerCircuitResource
     */
    public function powerCircuit(Request $request, string $powerCircuit): JsonResponse
    {
        return $this->one($request, $this->find(PowerCircuit::class, $powerCircuit), PowerCircuitResource::class);
    }

    /**
     * Add a power circuit
     *
     * In a room, in its client. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam room string required Example: :room
     * @bodyParam name string required Example: Circuit 14
     * @bodyParam panel string No-example
     * @bodyParam breaker string Example: 14
     * @bodyParam voltage integer Example: 120
     * @bodyParam amps integer Example: 20
     * @bodyParam receptacle string Example: L5-20R
     * @bodyParam note string No-example
     *
     * @apiResource 201 App\Http\Resources\PowerCircuitResource
     */
    public function storePowerCircuit(Request $request, Power $power): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::POWER_CIRCUIT), 'room']);
        Validator::make($body, ['room' => ['required', 'string']])->validate();
        $room = $this->resolve(Room::class, $body['room'], 'room');
        $this->workIn($room);
        $circuit = $power->addCircuit($this->token($request), $room, $this->translate($body, self::POWER_CIRCUIT));

        return $this->one($request, $circuit->fresh(), PowerCircuitResource::class, status: 201);
    }

    /**
     * Edit a power circuit
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam panel string No-example
     * @bodyParam breaker string Example: 14
     * @bodyParam voltage integer Example: 120
     * @bodyParam amps integer Example: 20
     * @bodyParam receptacle string Example: L5-20R
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\PowerCircuitResource
     */
    public function updatePowerCircuit(Request $request, string $powerCircuit, Power $power): JsonResponse
    {
        $circuit = $this->find(PowerCircuit::class, $powerCircuit);
        $this->workIn($circuit);
        $body = $this->body($request, array_keys(self::POWER_CIRCUIT));
        $power->saveCircuit($this->token($request), $circuit, $this->translate($body, self::POWER_CIRCUIT));

        return $this->one($request, $circuit->fresh(), PowerCircuitResource::class);
    }

    /** Records at the location in the query. VLANs and subnets count the location's client's ones at every location. */
    private function byLocation(Request $request, Builder $query): void
    {
        if (! $request->filled('location')) {
            return;
        }
        if (in_array($query->getModel()::class, [Vlan::class, Subnet::class], true)) {
            $query->atLocation(Location::withoutGlobalScope(OrganizationScope::class)->where('public_id', (string) $request->query('location'))->first());
        } else {
            $query->where('location_id', PublicIds::key(Location::class, $request->query('location')) ?? 0);
        }
    }

    /**
     * The body's `locations`, a list of location ids, as the write classes take them: integer keys found in the
     * company and the client. Nothing when the body leaves them out.
     *
     * @param  array<string, mixed>  $body
     * @return array{location_ids?: list<int>}
     */
    private function locations(array $body): array
    {
        if (! array_key_exists('locations', $body)) {
            return [];
        }
        Validator::make($body, ['locations' => ['present', 'nullable', 'array'], 'locations.*' => ['string']])->validate();

        return ['location_ids' => array_map(fn ($id) => $this->key(Location::class, $id, 'locations'), array_values($body['locations'] ?? []))];
    }

    /**
     * A record that belongs to a subnet, found through the subnet so a wrong pairing is a 404.
     *
     * @param  class-string<IpRange|IpAddress>  $model
     */
    private function childOf(string $model, string $subnet, string $publicId): IpRange|IpAddress
    {
        $subnet = $this->find(Subnet::class, $subnet);

        return $this->find($model::query()->where('subnet_id', $subnet->getKey()), $publicId);
    }

    /**
     * References are public ids, as text: anything else is refused before it is looked up.
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function texts(array $body, array $fields): array
    {
        Validator::make($body, array_fill_keys($fields, ['nullable', 'string']))->validate();

        return $body;
    }

    /**
     * A circuit's body: its ends as `a` and `z`, each with a location and equipment, as the record reads them. Only the
     * keys sent change.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function circuitData(array $body): array
    {
        Validator::make($body, [
            ...array_fill_keys(array_keys(self::CIRCUIT_REFERENCES), ['nullable', 'string']),
            ...array_fill_keys(['planned_install_on', 'installed_on', 'disconnected_on'], ['nullable', 'date_format:Y-m-d']),
            'cellular' => ['sometimes', 'array:line_number,imei,sim_iccid'], 'cellular.*' => ['nullable', 'string'],
            'a' => ['sometimes', 'array:location,equipment'], 'a.location' => ['nullable', 'string'], 'a.equipment' => ['nullable', 'string'],
            'z' => ['sometimes', 'array:location,equipment'], 'z.location' => ['nullable', 'string'], 'z.equipment' => ['nullable', 'string'],
        ])->validate();

        $data = [...$this->translate($body, self::CIRCUIT, self::CIRCUIT_REFERENCES),
            ...$this->translate(is_array($body['cellular'] ?? null) ? $body['cellular'] : [], self::CELLULAR)];
        foreach (['a', 'z'] as $end) {
            foreach (['location' => Location::class, 'equipment' => Asset::class] as $field => $model) {
                if (is_array($body[$end] ?? null) && array_key_exists($field, $body[$end])) {
                    $data[$end.'_'.($field === 'location' ? 'location_id' : 'asset_id')] = $this->key($model, $body[$end][$field], "{$end}.{$field}");
                }
            }
        }

        return $data;
    }

    /** @return array<string, string> */
    private function circuitNames(): array
    {
        return [...self::apiNames(self::CIRCUIT, self::CIRCUIT_REFERENCES), ...array_map(fn ($f) => "cellular.{$f}", array_flip(self::CELLULAR)), 'a_location_id' => 'a.location', 'a_asset_id' => 'a.equipment',
            'z_location_id' => 'z.location', 'z_asset_id' => 'z.equipment'];
    }
}
