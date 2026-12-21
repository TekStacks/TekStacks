<?php

namespace App\Network;

use App\Auth\Actor;
use App\Models\Location;
use App\Models\Room;
use App\Network\Concerns\WritesNetwork;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Rooms at a location: add, edit and delete, which need network.manage and the plan's network. The equipment form can
 * also add a room by name, as it adds a location: that needs catalog.manage, since a room on equipment is part of where
 * it is, with or without network documentation.
 */
final class Rooms
{
    use WritesNetwork;

    /** @param  array<string, mixed>  $data  name, floor, notes */
    public function add(?Actor $actor, Location $location, array $data): Room
    {
        $this->authorize($actor);

        return $this->make($location, $this->validated(null, $data));
    }

    /** A room added from the equipment form, by name and floor. */
    public function addForEquipment(?Actor $actor, Location $location, string $name, ?string $floor = null): Room
    {
        Authorize::to($actor, 'catalog.manage');

        return $this->make($location, $this->validated(null, ['name' => $name, 'floor' => $floor]));
    }

    /** @param  array<string, mixed>  $data  the fields to change */
    public function save(?Actor $actor, Room $room, array $data): Room
    {
        $this->authorize($actor);

        $room->update($this->validated($room, $data));

        return $room;
    }

    /** Its racks stay, at the same location, without a room. */
    public function delete(?Actor $actor, Room $room): void
    {
        $this->authorize($actor);

        $room->delete();
    }

    /** @param  array<string, mixed>  $data */
    private function make(Location $location, array $data): Room
    {
        $room = new Room($data);
        $room->location_id = $location->getKey();
        $room->organization_id = $location->organization_id;
        $room->save();

        return $room;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(?Room $room, array $data): array
    {
        $data = NetworkForms::clean(Arr::only($data, ['name', 'floor', 'notes']));
        Validator::make($data, [
            'name' => [...($room === null ? [] : ['sometimes']), 'required', 'string', 'max:120'],
            'floor' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ])->validate();

        return $data;
    }
}
