<?php

namespace App\Http\Resources;

use App\Models\Rack;
use Illuminate\Http\Request;

/**
 * A rack, for /v1/racks. What is in it, `equipment` and `items`, appears when included; equipment only for a reader
 * with assets.view.
 *
 * @property Rack $resource
 */
class RackResource extends PublicResource
{
    public const OBJECT = 'rack';

    public const WITH = ['location', 'room'];

    public const INCLUDES = ['assets' => AssetResource::class, 'items' => RackItemResource::class];

    protected function fields(Request $request): array
    {
        $rack = $this->resource;

        return [
            'name' => $rack->name,
            'location' => $this->stub('location'),
            'room' => $this->stub('room'),
            'type' => $rack->type,
            'height_u' => $rack->height_u,
            'usable_u' => $rack->usable_u,
            'numbering' => $rack->numbering,
            'depth_in' => $rack->depth_in,
            'notes' => $rack->notes,
            'equipment' => $this->whenCan('assets.view', fn () => AssetResource::collection($this->whenLoaded('assets'))),
            'items' => RackItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
