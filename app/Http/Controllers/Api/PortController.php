<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CableResource;
use App\Http\Resources\LagResource;
use App\Http\Resources\PortResource;
use App\Http\Resources\PowerFeedResource;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\Lag;
use App\Models\Port;
use App\Models\PowerCircuit;
use App\Models\PowerFeed;
use App\Network\Cables;
use App\Network\PortPanel;
use App\Network\Ports;
use App\Network\Power;
use App\Support\PublicIds;
use App\Writes\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * A device's ports, link aggregation groups and power, and the cables between devices, through Ports, Cables and
 * Power with the token as the actor. A port is addressed by its number, since a
 * port nobody described has no record. Connecting a port already in use is refused with 409 instead of moving the old
 * cable, unlike the port map, so an integration never removes a connection it did not name.
 *
 * @group Infrastructure
 *
 * @subgroup Ports, cables and power
 */
class PortController extends ApiController
{
    private const PORT = ['name', 'kind', 'speed', 'poe', 'technology', 'uplink', 'mode', 'native_vlan', 'tagged_all', 'tagged_vlans', 'lag', 'note'];

    private const CABLE = ['type' => 'cable_type', 'color' => 'cable_color', 'length' => 'cable_length', 'length_unit' => 'cable_length_unit', 'label' => 'cable_label', 'note' => 'note'];

    /**
     * List its ports
     *
     * Every port from 1 to its count, one list; a port nobody described has a null id. meta.port_count is the count.
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResourceCollection App\Http\Resources\PortResource unpaged
     *
     * @apiResourceAdditional {"meta": {"port_count": 2}}
     */
    public function ports(Request $request, string $asset): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $described = $asset->ports()->get()->keyBy('number');
        $count = max((int) $asset->port_count, (int) $described->keys()->max());
        $ports = new Collection;
        for ($n = 1; $n <= $count; $n++) {
            $ports->push($described->get($n) ?? $this->blankPort($asset, $n));
        }
        PortResource::load(new Collection($ports->filter(fn (Port $p) => $p->exists)->values()->all()));
        $ports->each(fn (Port $p) => $p->setRelation('asset', $asset));

        return PortResource::collection($ports)->additional(['meta' => ['port_count' => $count]])->response();
    }

    /**
     * Get a port
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\PortResource
     */
    public function port(Request $request, string $asset, int $number): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);

        return $this->portResponse($asset, $number);
    }

    /**
     * Describe a port
     *
     * From 1 to 512. Only the fields sent change and its cable stays (cables are under Cables). A number past the
     * count raises the count. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string Example: Gi1/0/12
     * @bodyParam kind string rj45, sfp, sfp_plus, sfp28, qsfp, fc or other. No-example
     * @bodyParam speed string No-example
     * @bodyParam poe string No-example
     * @bodyParam technology string No-example
     * @bodyParam uplink boolean No-example
     * @bodyParam mode string access, trunk or hybrid. Example: access
     * @bodyParam native_vlan string A VLAN's id. Example: :vlan
     * @bodyParam tagged_all boolean On a trunk, every VLAN. No-example
     * @bodyParam tagged_vlans string[] VLAN ids, on a trunk. No-example
     * @bodyParam lag string One of its link aggregation groups. No-example
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\PortResource
     */
    public function updatePort(Request $request, string $asset, int $number, Ports $ports): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, self::PORT);
        $this->refuseDisposed($asset);
        abort_unless($number >= 1 && $number <= 512, 404);
        Validator::make($body, ['tagged_vlans' => ['nullable', 'array'], 'native_vlan' => ['nullable', 'string'], 'lag' => ['nullable', 'string'], 'uplink' => ['boolean'], 'tagged_all' => ['boolean']])->validate();

        $data = $this->portState($asset, $number);
        foreach ($body as $field => $value) {
            $data[match ($field) {
                'uplink' => 'is_uplink',
                'tagged_vlans' => 'tagged',
                default => $field,
            }] = $value;
        }

        $this->named(['is_uplink' => 'uplink', 'tagged' => 'tagged_vlans'], fn () => $ports->save($this->token($request), $asset, $number, $data, replace: false));

        return $this->portResponse($asset->fresh(), $number);
    }

    /**
     * Lay out its ports
     *
     * From runs of the same type, speed and PoE, as Set up ports does on the screen. Described ports past the end
     * stay. Answers with the ports. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam runs object[] required Example: [{"count": 24, "kind": "rj45", "poe": "poe_plus"}, {"count": 4, "kind": "sfp_plus"}]
     * @bodyParam runs[].count integer required No-example
     * @bodyParam runs[].kind string No-example
     * @bodyParam runs[].speed string No-example
     * @bodyParam runs[].poe string No-example
     *
     * @apiResourceCollection App\Http\Resources\PortResource unpaged
     */
    public function layout(Request $request, string $asset, Ports $ports): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['runs']);
        $this->refuseDisposed($asset);
        Validator::make($body, [
            'runs' => ['required', 'array', 'min:1', 'max:50'],
            'runs.*' => ['array:count,kind,speed,poe'],
            'runs.*.count' => ['required', 'integer', 'min:1', 'max:512'],
            'runs.*.kind' => ['nullable', Rule::in(array_keys(Port::KINDS))],
            'runs.*.speed' => ['nullable', 'string', 'max:20'],
            'runs.*.poe' => ['nullable', Rule::in(array_keys(Port::POE))],
        ])->validate();

        try {
            $ports->layout($this->token($request), $asset, $body['runs']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['runs' => [$e->getMessage().'.']]);
        }

        return $this->ports($request, $asset->public_id);
    }

    /**
     * List its link aggregation groups
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\LagResource
     */
    public function lags(Request $request, string $asset): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);

        return $this->list($request, Lag::query()->where('asset_id', $asset->getKey()), LagResource::class);
    }

    /**
     * Get a link aggregation group
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\LagResource
     */
    public function lag(Request $request, string $asset, string $lag): JsonResponse
    {
        return $this->one($request, $this->lagOf($asset, $lag), LagResource::class);
    }

    /**
     * Add a link aggregation group
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string required Example: Po1
     * @bodyParam protocol string lacp or static. No-example
     * @bodyParam note string No-example
     * @bodyParam ports integer[] Member port numbers. Example: [25, 26]
     *
     * @apiResource 201 App\Http\Resources\LagResource
     */
    public function storeLag(Request $request, string $asset, Ports $ports): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['name', 'protocol', 'note', 'ports']);
        $this->refuseDisposed($asset);
        $lag = $ports->addLag($this->token($request), $asset, $body);

        return $this->one($request, $lag->fresh(), LagResource::class, status: 201);
    }

    /**
     * Edit a link aggregation group
     *
     * Without ports, the members stay as they are. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam protocol string lacp or static. No-example
     * @bodyParam note string No-example
     * @bodyParam ports integer[] Member port numbers. Example: [25, 26]
     *
     * @apiResource App\Http\Resources\LagResource
     */
    public function updateLag(Request $request, string $asset, string $lag, Ports $ports): JsonResponse
    {
        $lag = $this->lagOf($asset, $lag);
        $this->workIn($lag->asset);
        $body = $this->body($request, ['name', 'protocol', 'note', 'ports']);
        $ports->saveLag($this->token($request), $lag, [...$body, 'ports' => $body['ports'] ?? $lag->ports()->pluck('number')->all()]);

        return $this->one($request, $lag->fresh(), LagResource::class);
    }

    /**
     * Remove a link aggregation group
     *
     * Its ports are kept, outside any group. Answers with the groups left. Needs `network.manage` and the plan's
     * Network documentation.
     *
     * @apiResourceCollection App\Http\Resources\LagResource
     */
    public function removeLag(Request $request, string $asset, string $lag, Ports $ports): JsonResponse
    {
        $lag = $this->lagOf($asset, $lag);
        $this->workIn($lag->asset);
        $this->body($request, []);
        $ports->deleteLag($this->token($request), $lag);

        return $this->lags($request, $asset);
    }

    /**
     * List cables
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam equipment string Either end. Example: :asset
     * @queryParam circuit string No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\CableResource
     */
    public function cables(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['equipment' => ['sometimes', 'string'], 'circuit' => ['sometimes', 'string']]);
        $query = Connection::query();
        if ($request->filled('equipment')) {
            $key = PublicIds::key(Asset::class, $request->query('equipment')) ?? 0;
            $query->where(fn (Builder $q) => $q->where('a_asset_id', $key)->orWhere('z_asset_id', $key));
        }
        if ($request->filled('circuit')) {
            $key = PublicIds::key(Circuit::class, $request->query('circuit')) ?? 0;
            $query->where(fn (Builder $q) => $q->where('a_circuit_id', $key)->orWhere('z_circuit_id', $key));
        }

        return $this->list($request, $query, CableResource::class);
    }

    /**
     * Get a cable
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\CableResource
     */
    public function cable(Request $request, string $cable): JsonResponse
    {
        return $this->one($request, $this->find(Connection::class, $cable), CableResource::class);
    }

    /**
     * Connect a cable
     *
     * From a port of the A equipment to a port of the Z equipment, or to a circuit. Either port already connected is a
     * 409: the old cable is never moved, so disconnect it first. A circuit goes on the Z end. Needs `network.manage`
     * and the plan's Network documentation.
     *
     * @bodyParam a object required The equipment and port it starts from.
     * @bodyParam a.equipment string required Example: :asset
     * @bodyParam a.port integer required Example: 12
     * @bodyParam a.side string front or rear, on a patch panel. No-example
     * @bodyParam z object required The equipment and port, or a circuit. No-example
     * @bodyParam z.equipment string Example: :other_asset
     * @bodyParam z.port integer Example: 1
     * @bodyParam z.side string No-example
     * @bodyParam z.circuit string No-example
     * @bodyParam type string cat5e, cat6, cat6a, cat8, om3, om4, om5, os2, dac, aoc, coax, console or other. Example: cat6
     * @bodyParam color string Example: blue
     * @bodyParam length number Example: 2
     * @bodyParam length_unit string m or ft. No-example
     * @bodyParam label string No-example
     * @bodyParam note string No-example
     *
     * @apiResource 201 App\Http\Resources\CableResource
     */
    public function connect(Request $request, Ports $ports): JsonResponse
    {
        $body = $this->body($request, ['a', 'z', ...array_keys(self::CABLE)]);
        Validator::make($body, [
            'a' => ['required', 'array:equipment,port,side'],
            'a.equipment' => ['required', 'string'],
            'a.port' => ['required', 'integer', 'between:1,512'],
            'a.side' => ['nullable', Rule::in(array_keys(Connection::SIDES))],
            'z' => ['required', 'array:equipment,port,side,circuit'],
            'z.equipment' => ['nullable', 'string', 'required_without:z.circuit', 'prohibits:z.circuit'],
            'z.port' => ['nullable', 'integer', 'min:1'],
            'z.side' => ['nullable', Rule::in(array_keys(Connection::SIDES))],
            'z.circuit' => ['nullable', 'string'],
        ], ['z.equipment.required_without' => 'Name the equipment or the circuit at the Z end.'])->validate();

        $asset = $this->resolve(Asset::class, $body['a']['equipment'], 'a.equipment');
        $this->workIn($asset);
        $this->refuseDisposed($asset);
        $number = (int) $body['a']['port'];
        $rear = $asset->network_role === 'patch_panel' && ($body['a']['side'] ?? 'front') === 'rear';
        $entry = PortPanel::for($asset)['ports'][$number] ?? [];
        if (($rear ? $entry['rear'] ?? null : $entry['connection'] ?? null) !== null) {
            throw new Conflict('Port '.$number.' of '.$asset->networkName().' is already connected.');
        }

        $prefix = $rear ? 'rear_' : '';
        $data = [...$this->portState($asset, $number), ...[
            $prefix.'far_asset' => $body['z']['equipment'] ?? null,
            $prefix.'far_port' => $body['z']['port'] ?? null,
            $prefix.'far_side' => $body['z']['side'] ?? null,
            $prefix.'far_circuit' => $body['z']['circuit'] ?? null,
        ]];
        foreach (self::CABLE as $field => $column) {
            $data[$prefix.($field === 'note' ? 'cable_note' : $column)] = $body[$field] ?? null;
        }

        $this->named([$prefix.'far_asset' => 'z.equipment', $prefix.'far_port' => 'z.port', $prefix.'far_side' => 'z.side', $prefix.'far_circuit' => 'z.circuit', 'number' => 'a.port'],
            fn () => $ports->save($this->token($request), $asset, $number, $data, replace: false));

        $entry = PortPanel::for($asset->fresh())['ports'][$number];

        return $this->one($request, $rear ? $entry['rear'] : $entry['connection'], CableResource::class, status: 201);
    }

    /**
     * Describe a cable
     *
     * The cable's fields; its ends stay. To move an end, disconnect it and connect again. Needs `network.manage` and
     * the plan's Network documentation.
     *
     * @bodyParam type string cat5e, cat6, cat6a, cat8, om3, om4, om5, os2, dac, aoc, coax, console or other. Example: cat6
     * @bodyParam color string Example: blue
     * @bodyParam length number Example: 2
     * @bodyParam length_unit string m or ft. No-example
     * @bodyParam label string No-example
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\CableResource
     */
    public function updateCable(Request $request, string $cable, Cables $cables): JsonResponse
    {
        $connection = $this->find(Connection::class, $cable);
        $this->workIn($connection);
        $body = $this->body($request, array_keys(self::CABLE));
        $this->named(array_flip(self::CABLE), fn () => $cables->saveCable($this->token($request), $connection, $this->translate($body, self::CABLE)));

        return $this->one($request, $connection->fresh(), CableResource::class);
    }

    /**
     * Disconnect a cable
     *
     * The record of the connection goes; both devices and their ports stay. Needs `network.manage` and the plan's
     * Network documentation.
     *
     * @response {"data":null,"meta":{"disconnected":"con_Qm7Rt2WxLp"}}
     */
    public function disconnect(Request $request, string $cable, Cables $cables): JsonResponse
    {
        $connection = $this->find(Connection::class, $cable);
        $this->workIn($connection);
        $this->body($request, []);
        $cables->disconnect($this->token($request), $connection);

        return response()->json(['data' => null, 'meta' => ['disconnected' => $connection->public_id]]);
    }

    /**
     * Get its power
     *
     * What feeds it, and in meta what it draws and, for a UPS or PDU, can supply, in watts. Needs `network.view` and
     * the plan's Network documentation.
     *
     * @apiResourceCollection App\Http\Resources\PowerFeedResource unpaged
     *
     * @apiResourceAdditional {"meta": {"watts": 350, "capacity": null}}
     */
    public function power(Request $request, string $asset): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $feeds = PowerFeed::where('asset_id', $asset->getKey())->orderBy('id')->get();

        return PowerFeedResource::collection(PowerFeedResource::load($feeds))
            ->additional(['meta' => ['watts' => $asset->power_watts, 'capacity' => $asset->power_capacity_w]])->response();
    }

    /**
     * Set its draw
     *
     * null clears. Answers as Get its power does. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam watts integer What it draws. Example: 350
     * @bodyParam capacity integer What a UPS or PDU can supply. No-example
     *
     * @apiResourceCollection App\Http\Resources\PowerFeedResource unpaged
     *
     * @apiResourceAdditional {"meta": {"watts": 350, "capacity": null}}
     */
    public function updatePower(Request $request, string $asset, Power $power): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['watts', 'capacity']);
        $this->refuseDisposed($asset);
        $data = [
            'power_watts' => array_key_exists('watts', $body) ? $body['watts'] : $asset->power_watts,
            'power_capacity_w' => array_key_exists('capacity', $body) ? $body['capacity'] : $asset->power_capacity_w,
        ];
        $this->named(['power_watts' => 'watts', 'power_capacity_w' => 'capacity'], fn () => $power->saveDraw($this->token($request), $asset, $data));

        return $this->power($request, $asset->public_id);
    }

    /**
     * Add a power feed
     *
     * From a power circuit, or from a UPS or PDU, of its own client. Needs `network.manage` and the plan's Network
     * documentation.
     *
     * @bodyParam circuit string A power circuit's id; or source. Example: :powerCircuit
     * @bodyParam source string A UPS or PDU's id. No-example
     * @bodyParam outlet string No-example
     * @bodyParam side string A or B. Example: A
     *
     * @apiResource 201 App\Http\Resources\PowerFeedResource
     */
    public function storeFeed(Request $request, string $asset, Power $power): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['circuit', 'source', 'outlet', 'side']);
        Validator::make($body, [
            'circuit' => ['nullable', 'string', 'required_without:source', 'prohibits:source'],
            'source' => ['nullable', 'string'],
            'outlet' => ['nullable', 'string'],
            'side' => ['nullable', 'string'],
        ], ['circuit.required_without' => 'Name the power circuit or the UPS or PDU it is fed from.'])->validate();
        $this->refuseDisposed($asset);
        $source = isset($body['circuit'])
            ? $this->resolve(PowerCircuit::class, $body['circuit'], 'circuit')
            : $this->resolve(Asset::class, $body['source'], 'source');

        $feed = $power->addFeed($this->token($request), $asset, $source, $body['outlet'] ?? null, $body['side'] ?? null);

        return $this->one($request, $feed->fresh(), PowerFeedResource::class, status: 201);
    }

    /**
     * Remove a power feed
     *
     * Answers as Get its power does. Needs `network.manage` and the plan's Network documentation.
     *
     * @apiResourceCollection App\Http\Resources\PowerFeedResource unpaged
     */
    public function removeFeed(Request $request, string $asset, string $feed, Power $power): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $this->body($request, []);
        $feed = $this->find(PowerFeed::query()->where('asset_id', $asset->getKey()), $feed);
        $power->removeFeed($this->token($request), $feed);

        return $this->power($request, $asset->public_id);
    }

    /**
     * The port map's form for port $number as it stands: its description and both of its connections, so a save that
     * changes one thing leaves the rest exactly as it was.
     *
     * @return array<string, mixed>
     */
    private function portState(Asset $asset, int $number): array
    {
        $entry = PortPanel::for($asset)['ports'][$number] ?? [];
        $port = $entry['port'] ?? null;

        return [
            ...($port?->only(['name', 'kind', 'speed', 'poe', 'technology', 'is_uplink', 'mode', 'tagged_all', 'note']) ?? []),
            'native_vlan' => $port?->nativeVlan?->public_id,
            'tagged' => $port?->taggedVlans->pluck('public_id')->all() ?? [],
            'lag' => $port?->lag?->public_id,
            ...$this->linkState($asset, $entry['connection'] ?? null, ''),
            ...$this->linkState($asset, $entry['rear'] ?? null, 'rear_'),
        ];
    }

    /** @return array<string, mixed> */
    private function linkState(Asset $asset, ?Connection $connection, string $prefix): array
    {
        if ($connection === null) {
            return [$prefix.'far_asset' => null, $prefix.'far_circuit' => null];
        }
        $there = Connection::otherEnd($connection->endOf($asset));

        return [
            $prefix.'far_asset' => ($there === 'a' ? $connection->aAsset : $connection->zAsset)?->public_id,
            $prefix.'far_port' => $connection->{$there.'_port_number'},
            $prefix.'far_side' => $connection->sideOf($there),
            $prefix.'far_circuit' => ($there === 'a' ? $connection->aCircuit : $connection->zCircuit)?->public_id,
            $prefix.'cable_type' => $connection->cable_type, $prefix.'cable_color' => $connection->cable_color, $prefix.'cable_length' => $connection->cable_length,
            $prefix.'cable_length_unit' => $connection->cable_length_unit, $prefix.'cable_label' => $connection->cable_label,
        ];
    }

    private function portResponse(Asset $asset, int $number): JsonResponse
    {
        $port = $asset->ports()->where('number', $number)->first();
        if ($port === null) {
            abort_unless($number >= 1 && $number <= (int) $asset->port_count, 404);
            $port = $this->blankPort($asset, $number);

            return (new PortResource($port))->response();
        }

        return (new PortResource(PortResource::load($port)))->response();
    }

    /** A port nobody described: the defaults, no record, no id. */
    private function blankPort(Asset $asset, int $number): Port
    {
        $port = new Port(['number' => $number]);
        $port->asset_id = $asset->getKey();

        return $port->setRelation('asset', $asset)->setRelation('nativeVlan', null)->setRelation('taggedVlans', new Collection)->setRelation('lag', null);
    }

    private function lagOf(string $asset, string $lag): Lag
    {
        $asset = $this->find(Asset::class, $asset);

        return $this->find(Lag::query()->where('asset_id', $asset->getKey()), $lag);
    }

    private function refuseDisposed(Asset $asset): void
    {
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is disposed.');
        }
    }
}
