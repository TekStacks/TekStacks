<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\Room;
use App\Network\Concerns\WritesNetwork;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A client's racks and the shelves, blanking panels and cable managers in them. Each needs network.manage and the
 * plan's network. Equipment is placed in a rack by RackPlacement.
 */
final class Racks
{
    use WritesNetwork;

    /**
     * Adds a rack to the current client, or in $room, in the room's client.
     *
     * @param  array<string, mixed>  $data  the rack's fillable fields; location_id and room_id integer keys in the client
     */
    public function add(?Actor $actor, array $data, ?Room $room = null): Rack
    {
        $this->authorize($actor);

        if ($room !== null) {
            $data['room_id'] = $room->getKey();
        }
        $rack = new Rack($this->validated(null, $data, $room?->organization_id));
        if ($room !== null) {
            $rack->organization_id = $room->organization_id;
        }
        $rack->save();

        return $rack;
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, Rack $rack, array $data): Rack
    {
        $this->authorize($actor);

        $rack->update($this->validated($rack, $data, $rack->organization_id));

        return $rack;
    }

    /** The equipment in it stays; it is just no longer placed in a rack. */
    public function delete(?Actor $actor, Rack $rack): void
    {
        $this->authorize($actor);

        $rack->delete();
    }

    /**
     * Adds a shelf, blanking panel or other item at a U. Placement errors come back on rack_u.
     *
     * @param  array<string, mixed>  $data  kind, label, notes, and rack_u, rack_units, rack_depth, rack_face
     */
    public function addItem(?Actor $actor, Rack $rack, array $data): RackItem
    {
        $this->authorize($actor);

        $item = new RackItem($this->validatedItem(null, $data));
        $this->placeItem($actor, $item, $rack, $data);

        return $item;
    }

    /** @param  array<string, mixed>  $data  as for addItem; the placement fields move it */
    public function saveItem(?Actor $actor, RackItem $item, array $data): RackItem
    {
        $this->authorize($actor);

        $item->fill($this->validatedItem($item, $data));
        $this->placeItem($actor, $item, $item->rack, $data);

        return $item;
    }

    /** Equipment on a shelf stays at the rack's location, no longer in the rack. */
    public function removeItem(?Actor $actor, RackItem $item): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($item) {
            // One save each, so every piece of equipment has its own audit entry.
            $item->assets()->get()->each(fn (Asset $asset) => $asset->forceFill(['rack_id' => null, 'shelf_id' => null])->save());
            $item->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    private function placeItem(?Actor $actor, RackItem $item, Rack $rack, array $data): void
    {
        app(RackPlacement::class)->placeItem($actor, $item, $rack, (int) ($data['rack_u'] ?? $item->rack_u), (int) ($data['rack_units'] ?? $item->rack_units ?? 1),
            array_key_exists('rack_depth', $data) ? $data['rack_depth'] : $item->rack_depth, $data['rack_face'] ?? $item->rack_face ?? 'front');
    }

    /**
     * The form's rules. A room sets the location, so a rack is never in a room at another location, and usable U is
     * at most the height.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Rack $rack, array $data, ?int $organizationId): array
    {
        $data = NetworkForms::clean(Arr::only($data, (new Rack)->getFillable()));
        $organizationId = NetworkForms::organizationId($organizationId);
        $after = [...($rack?->only($rack->getFillable()) ?? []), ...$data];

        Validator::make($after, [
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Rack::TYPES))],
            'location_id' => ['nullable', 'integer', self::inClient(Location::class, $organizationId, 'Pick one of the listed locations.')],
            'room_id' => ['nullable', 'integer', self::inClient(Room::class, $organizationId, 'Pick one of the listed rooms.')],
            'height_u' => ['required', 'integer', 'between:1,60'],
            'usable_u' => ['nullable', 'integer', 'between:1,60'],
            'numbering' => ['required', Rule::in(['bottom', 'top'])],
            'depth_in' => ['nullable', 'integer', 'between:1,60'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ], [], ['location_id' => 'location', 'room_id' => 'room', 'height_u' => 'height', 'usable_u' => 'usable', 'numbering' => 'U 1 is at the', 'depth_in' => 'depth'])->validate();

        if (filled($after['room_id'] ?? null)) {
            $data['location_id'] = Room::withoutGlobalScope(OrganizationScope::class)->whereKey($after['room_id'])->value('location_id');
        }
        if (filled($after['usable_u'] ?? null) && (int) $after['usable_u'] > (int) $after['height_u']) {
            $data['usable_u'] = $after['height_u'];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validatedItem(?RackItem $item, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, ['kind', 'label', 'notes']));
        Validator::make($data, [
            'kind' => [...($item === null ? [] : ['sometimes']), 'required', Rule::in(array_keys(RackItem::KINDS))],
            'label' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['kind' => 'what it is'])->validate();

        return $data;
    }
}
