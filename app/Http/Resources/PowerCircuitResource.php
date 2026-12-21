<?php

namespace App\Http\Resources;

use App\Models\PowerCircuit;
use Illuminate\Http\Request;

/**
 * A power circuit in a room (panel, breaker, voltage), for /v1/power-circuits.
 *
 * @property PowerCircuit $resource
 */
class PowerCircuitResource extends PublicResource
{
    public const OBJECT = 'power_circuit';

    public const WITH = ['room'];

    protected function fields(Request $request): array
    {
        $circuit = $this->resource;

        return [
            'room' => $this->stub('room'),
            'name' => $circuit->name,
            'panel' => $circuit->panel,
            'breaker' => $circuit->breaker,
            'voltage' => $circuit->voltage,
            'amps' => $circuit->amps,
            'receptacle' => $circuit->receptacle,
            'note' => $circuit->note,
        ];
    }
}
