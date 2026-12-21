<?php

namespace App\Http\Resources;

use App\Models\PowerFeed;
use Illuminate\Http\Request;

/**
 * One feed powering a piece of equipment, from a power circuit or from source equipment (a UPS or PDU), for
 * /v1/equipment/{ast}/power.
 *
 * @property PowerFeed $resource
 */
class PowerFeedResource extends PublicResource
{
    public const OBJECT = 'power_feed';

    public const WITH = ['asset', 'circuit', 'source'];

    protected function fields(Request $request): array
    {
        return [
            'equipment' => $this->stub('asset'),
            'circuit' => $this->stub('circuit'),
            'source' => $this->stub('source'),
            'outlet' => $this->resource->outlet,
            'side' => $this->resource->side,
        ];
    }
}
