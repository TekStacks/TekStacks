<?php

namespace App\Http\Resources;

use App\Models\Port;
use Illuminate\Http\Request;

/**
 * A described port on a piece of equipment, for /v1/equipment/{ast}/ports. Ports nobody described exist only as
 * numbers up to the equipment's port count.
 *
 * @property Port $resource
 */
class PortResource extends PublicResource
{
    public const OBJECT = 'port';

    public const WITH = ['asset', 'nativeVlan', 'taggedVlans', 'lag'];

    protected function fields(Request $request): array
    {
        $port = $this->resource;

        return [
            'equipment' => $this->stub('asset'),
            'number' => $port->number,
            'name' => $port->name,
            'kind' => $port->kind,
            'speed' => $port->speed,
            'poe' => $port->poe,
            'technology' => $port->technology,
            'uplink' => (bool) $port->is_uplink,
            'mode' => $port->mode,
            'native_vlan' => $this->stub('nativeVlan'),
            'tagged_all' => (bool) $port->tagged_all,
            'tagged_vlans' => $this->stubs('taggedVlans'),
            'lag' => $this->stub('lag'),
            'note' => $port->note,
        ];
    }
}
