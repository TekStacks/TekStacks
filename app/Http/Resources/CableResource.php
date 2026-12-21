<?php

namespace App\Http\Resources;

use App\Models\Connection;
use Illuminate\Http\Request;

/**
 * A cable between two ends, each a port on equipment or a circuit, for /v1/cables.
 *
 * @property Connection $resource
 */
class CableResource extends PublicResource
{
    public const OBJECT = 'cable';

    public const WITH = ['aAsset', 'aCircuit', 'zAsset', 'zCircuit'];

    protected function fields(Request $request): array
    {
        $cable = $this->resource;

        return [
            'a' => $this->end('a'),
            'z' => $this->end('z'),
            'type' => $cable->cable_type,
            'color' => $cable->cable_color,
            'length' => $cable->cable_length,
            'length_unit' => $cable->cable_length_unit,
            'label' => $cable->cable_label,
            'note' => $cable->note,
        ];
    }

    /** @return array<string, mixed> */
    private function end(string $end): array
    {
        return [
            'equipment' => $this->stub($end.'Asset'),
            'port' => $this->resource->{$end.'_port'},
            'port_number' => $this->resource->{$end.'_port_number'},
            'side' => $this->resource->{$end.'_side'},
            'circuit' => $this->stub($end.'Circuit'),
        ];
    }
}
