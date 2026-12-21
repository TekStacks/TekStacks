<?php

namespace App\Http\Resources;

use App\Models\Vlan;
use Illuminate\Http\Request;

/**
 * A VLAN, for /v1/vlans. `locations` are where it is; empty means every location.
 *
 * @property Vlan $resource
 */
class VlanResource extends PublicResource
{
    public const OBJECT = 'vlan';

    public const WITH = ['locations'];

    protected function fields(Request $request): array
    {
        return [
            'number' => $this->resource->number,
            'name' => $this->resource->name,
            'locations' => $this->stubs('locations'),
            'description' => $this->resource->description,
        ];
    }
}
