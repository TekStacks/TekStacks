<?php

namespace App\Http\Controllers\Api;

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\AssetResource;
use App\Http\Resources\RackItemResource;
use App\Http\Resources\RackResource;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\Room;
use App\Network\RackPlacement;
use App\Network\Racks;
use App\Support\PublicIds;
use App\Writes\Conflict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Racks: racks and what is in them, the shelves, blanking panels and cable managers
 * placed in them, and placing equipment in a rack or on a shelf and taking it out again, through Racks and
 * RackPlacement with the token as the actor. Placement is checked as on the screens: inside the usable U, not over
 * anything else.
 *
 * @group Infrastructure
 *
 * @subgroup Racks
 */
class RackController extends ApiController
{
    private const RACK = ['name' => 'name', 'type' => 'type', 'height_u' => 'height_u', 'usable_u' => 'usable_u', 'numbering' => 'numbering',
        'depth_in' => 'depth_in', 'notes' => 'notes'];

    private const REFERENCES = ['location' => ['location_id', Location::class], 'room' => ['room_id', Room::class]];

    /** What ?include= expands on a rack: its equipment (with assets.view) and its items. */
    private const INCLUDES = ['equipment' => 'assets', 'items' => 'items'];

    /**
     * List racks
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam location string Example: :location
     * @queryParam room string No-example
     * @queryParam include string Any of equipment (needs assets.view), items. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\RackResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['location' => ['sometimes', 'string'], 'room' => ['sometimes', 'string']]);
        $query = Rack::query();
        foreach (['location' => [Location::class, 'location_id'], 'room' => [Room::class, 'room_id']] as $filter => [$model, $column]) {
            if ($request->filled($filter)) {
                $query->where($column, PublicIds::key($model, $request->query($filter)) ?? 0);
            }
        }

        return $this->list($request, $query, RackResource::class, expand: $this->rackIncludes($request));
    }

    /**
     * Get a rack
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @queryParam include string Any of equipment (needs assets.view), items. No-example
     *
     * @apiResource App\Http\Resources\RackResource
     */
    public function show(Request $request, string $rack): JsonResponse
    {
        return $this->rack($request, $this->find(Rack::class, $rack));
    }

    /**
     * Add a rack
     *
     * Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string required Example: Rack A
     * @bodyParam type string required two_post, four_post or enclosed. Example: four_post
     * @bodyParam height_u integer required 1 to 60. Example: 42
     * @bodyParam room string A room's id; sets the location. No-example
     * @bodyParam location string Example: :location
     * @bodyParam usable_u integer At most the height. No-example
     * @bodyParam numbering string bottom or top: where U 1 is. Example: bottom
     * @bodyParam depth_in integer No-example
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\RackResource
     */
    public function store(Request $request, Racks $racks): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::RACK), ...array_keys(self::REFERENCES)]);
        $this->requireClient();
        $rack = $this->named(self::apiNames(self::RACK, self::REFERENCES), fn () => $racks->add($this->token($request), $this->rackData($body)));

        return $this->rack($request, $rack->fresh(), 201);
    }

    /**
     * Edit a rack
     *
     * Only the fields sent change. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam name string No-example
     * @bodyParam type string No-example
     * @bodyParam height_u integer No-example
     * @bodyParam room string A room's id; sets the location. No-example
     * @bodyParam location string Example: :location
     * @bodyParam usable_u integer At most the height. No-example
     * @bodyParam numbering string bottom or top: where U 1 is. Example: bottom
     * @bodyParam depth_in integer No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\RackResource
     */
    public function update(Request $request, string $rack, Racks $racks): JsonResponse
    {
        $rack = $this->find(Rack::class, $rack);
        $this->workIn($rack);
        $body = $this->body($request, [...array_keys(self::RACK), ...array_keys(self::REFERENCES)]);
        $this->named(self::apiNames(self::RACK, self::REFERENCES), fn () => $racks->save($this->token($request), $rack, $this->rackData($body)));

        return $this->rack($request, $rack->fresh());
    }

    /**
     * List its items
     *
     * Shelves, blanking panels, cable managers and the like. Needs `network.view` and the plan's Network
     * documentation.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\RackItemResource
     */
    public function items(Request $request, string $rack): JsonResponse
    {
        $rack = $this->find(Rack::class, $rack);

        return $this->list($request, RackItem::query()->where('rack_id', $rack->getKey()), RackItemResource::class);
    }

    /**
     * Get a rack item
     *
     * Needs `network.view` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\RackItemResource
     */
    public function item(Request $request, string $rack, string $item): JsonResponse
    {
        return $this->one($request, $this->itemOf($rack, $item), RackItemResource::class);
    }

    /**
     * Add a rack item
     *
     * Inside the rack's usable U and not over anything else. Needs `network.manage` and the plan's Network
     * documentation.
     *
     * @bodyParam kind string required shelf, blank, cable_manager or other. Example: shelf
     * @bodyParam label string No-example
     * @bodyParam notes string No-example
     * @bodyParam position object required Where it goes. Example: {"rack_u": 20, "rack_units": 1}
     * @bodyParam position.rack_u integer required The lowest U it fills. Example: 20
     * @bodyParam position.rack_units integer 1 to 20, 1 by default. No-example
     * @bodyParam position.rack_depth string full or half. No-example
     * @bodyParam position.rack_face string front or rear. No-example
     *
     * @apiResource 201 App\Http\Resources\RackItemResource
     */
    public function storeItem(Request $request, string $rack, Racks $racks): JsonResponse
    {
        $rack = $this->find(Rack::class, $rack);
        $this->workIn($rack);
        $body = $this->body($request, ['kind', 'label', 'notes', 'position']);
        Validator::make($body, ['position' => ['required', 'array'], 'position.rack_u' => ['required']])->validate();
        $item = $this->named(['rack_u' => 'position.rack_u'], fn () => $racks->addItem($this->token($request), $rack, $this->itemData($body)));

        return $this->one($request, $item->fresh(), RackItemResource::class, status: 201);
    }

    /**
     * Edit a rack item
     *
     * Sending position moves it. Needs `network.manage` and the plan's Network documentation.
     *
     * @bodyParam kind string No-example
     * @bodyParam label string No-example
     * @bodyParam notes string No-example
     * @bodyParam position object No-example
     * @bodyParam position.rack_u integer No-example
     * @bodyParam position.rack_units integer 1 to 20, 1 by default. No-example
     * @bodyParam position.rack_depth string full or half. No-example
     * @bodyParam position.rack_face string front or rear. No-example
     *
     * @apiResource App\Http\Resources\RackItemResource
     */
    public function updateItem(Request $request, string $rack, string $item, Racks $racks): JsonResponse
    {
        $item = $this->itemOf($rack, $item);
        $this->workIn($item);
        $body = $this->body($request, ['kind', 'label', 'notes', 'position']);
        $this->named(['rack_u' => 'position.rack_u'], fn () => $racks->saveItem($this->token($request), $item, $this->itemData($body)));

        return $this->one($request, $item->fresh(), RackItemResource::class);
    }

    /**
     * Take an item out
     *
     * Equipment on a shelf stays at the rack's location, no longer in the rack. Answers with the rack. Needs
     * `network.manage` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\RackResource
     */
    public function removeItem(Request $request, string $rack, string $item, Racks $racks): JsonResponse
    {
        $item = $this->itemOf($rack, $item);
        $this->workIn($item);
        $this->body($request, []);
        $racks->removeItem($this->token($request), $item);

        return $this->rack($request, Rack::findOrFail($item->rack_id));
    }

    /**
     * Put it in a rack
     *
     * In the U positions (rack_u and the rest), on a rear side rail for 0U equipment (rack_side), or on a shelf.
     * Checked as on the screen. A warning worth showing comes back in meta.warning. Needs `network.manage` and the
     * plan's Network documentation.
     *
     * @bodyParam rack string A rack's id; or shelf. Example: :rack
     * @bodyParam rack_u integer The lowest U it fills. Example: 30
     * @bodyParam rack_units integer 1 to 20, 1 by default. Example: 1
     * @bodyParam rack_depth string full or half. No-example
     * @bodyParam rack_face string front or rear. No-example
     * @bodyParam rack_side string left or right, for a vertical mount. No-example
     * @bodyParam rack_role string Kept unless sent. No-example
     * @bodyParam shelf string A shelf's id, instead of rack. No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     *
     * @apiResourceAdditional {"meta": {"warning": null}}
     */
    public function place(Request $request, string $asset, RackPlacement $placement): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['rack', 'rack_u', 'rack_units', 'rack_depth', 'rack_face', 'rack_side', 'rack_role', 'shelf']);
        Validator::make($body, [
            'rack' => ['nullable', 'string', 'required_without:shelf', 'prohibits:shelf'],
            'shelf' => ['nullable', 'string'],
            'rack_u' => ['nullable', 'integer', Rule::requiredIf(isset($body['rack']) && blank($body['rack_side'] ?? null))],
            'rack_units' => ['nullable', 'integer', 'between:1,20'],
            'rack_depth' => ['nullable', Rule::in(['full', 'half'])],
            'rack_face' => ['nullable', Rule::in(['front', 'rear'])],
            'rack_side' => ['nullable', Rule::in(array_keys(Asset::RACK_SIDES))],
            'rack_role' => ['nullable', Rule::in(array_keys(Asset::RACK_ROLES))],
        ], ['rack.required_without' => 'Name the rack, or the shelf it sits on.'])->validate();
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is disposed.');
        }
        $token = $this->token($request);
        $warning = null;

        if (isset($body['shelf'])) {
            $shelf = $this->resolve(RackItem::query()->where('kind', 'shelf'), $body['shelf'], 'shelf');
            $placement->shelve($token, $asset, $shelf);
        } else {
            $rack = $this->resolve(Rack::class, $body['rack'], 'rack');
            $warning = $placement->fromForm($token, $asset, $rack, [
                ...$body,
                'rack_units' => $body['rack_units'] ?? 1,
                'rack_role' => array_key_exists('rack_role', $body) ? $body['rack_role'] : $asset->rack_role,
            ]);
        }

        AssetResource::load($asset = $asset->fresh());

        return (new AssetResource($asset))->additional(['meta' => ['warning' => $warning]])->response();
    }

    /**
     * Take it out of its rack
     *
     * Out of its rack or off its shelf; it stays at its location. Equipment in no rack is a 409. Needs
     * `network.manage` and the plan's Network documentation.
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function unrack(Request $request, string $asset, RackPlacement $placement): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $this->body($request, []);
        if ($asset->rack_id === null && $asset->shelf_id === null) {
            throw new Conflict('This equipment is not in a rack.');
        }
        $placement->remove($this->token($request), $asset);

        return $this->one($request, $asset->fresh(), AssetResource::class);
    }

    private function rack(Request $request, Rack $rack, int $status = 200): JsonResponse
    {
        RackResource::load($rack, $this->rackIncludes($request));

        return (new RackResource($rack))->response()->setStatusCode($status);
    }

    /** @return list<string> the relations ?include= expands; equipment needs assets.view as well */
    private function rackIncludes(Request $request): array
    {
        $asked = $this->includes($request, array_keys(self::INCLUDES));
        if (in_array('equipment', $asked, true) && ! $this->token($request)->can('assets.view')) {
            abort(AuthenticateApiToken::lacks($request, 'assets.view'));
        }

        return array_values(array_map(fn (string $include) => self::INCLUDES[$include], $asked));
    }

    private function itemOf(string $rack, string $item): RackItem
    {
        $rack = $this->find(Rack::class, $rack);

        return $this->find(RackItem::query()->where('rack_id', $rack->getKey()), $item);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function rackData(array $body): array
    {
        Validator::make($body, ['location' => ['nullable', 'string'], 'room' => ['nullable', 'string']])->validate();

        return $this->translate($body, self::RACK, self::REFERENCES);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function itemData(array $body): array
    {
        Validator::make($body, [
            'position' => ['sometimes', 'array:rack_u,rack_units,rack_depth,rack_face'],
            'position.rack_u' => ['sometimes', 'integer'], 'position.rack_units' => ['nullable', 'integer', 'between:1,20'],
            'position.rack_depth' => ['nullable', Rule::in(['full', 'half'])], 'position.rack_face' => ['nullable', Rule::in(['front', 'rear'])],
        ])->validate();

        return [...array_intersect_key($body, array_flip(['kind', 'label', 'notes'])), ...($body['position'] ?? [])];
    }
}
