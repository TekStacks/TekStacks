<?php

namespace App\Http\Resources;

use App\Models\RackItem;
use Illuminate\Http\Request;

/**
 * Something in a rack that is not equipment (a shelf, a blanking panel), for /v1/racks/{rck}/items.
 *
 * @property RackItem $resource
 */
class RackItemResource extends PublicResource
{
    public const OBJECT = 'rack_item';

    public const WITH = ['rack'];

    protected function fields(Request $request): array
    {
        $item = $this->resource;

        return [
            'rack' => $this->stub('rack'),
            'kind' => $item->kind,
            'label' => $item->label,
            'notes' => $item->notes,
            'position' => ['rack_u' => $item->rack_u, 'rack_units' => $item->rack_units, 'rack_depth' => $item->rack_depth, 'rack_face' => $item->rack_face],
        ];
    }
}
