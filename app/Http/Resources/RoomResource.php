<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;

/**
 * A room at a location (a closet, a server room), for /v1/rooms.
 *
 * @property Room $resource
 */
class RoomResource extends PublicResource
{
    public const OBJECT = 'room';

    public const WITH = ['location'];

    protected function fields(Request $request): array
    {
        return [
            'name' => $this->resource->name,
            'location' => $this->stub('location'),
            'floor' => $this->resource->floor,
            'notes' => $this->resource->notes,
        ];
    }
}
