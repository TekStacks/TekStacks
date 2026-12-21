<?php

namespace App\Http\Resources;

use App\Models\LicenseSeat;
use Illuminate\Http\Request;

/**
 * A seat of a license given to an employee, or to equipment or a virtual machine for a per device license, for GET
 * /v1/licenses/{lic}/seats. `holder` is the employee, the equipment or the virtual machine; its id's prefix says which.
 *
 * @property LicenseSeat $resource
 */
class SeatResource extends PublicResource
{
    public const OBJECT = 'seat';

    public const WITH = ['license.software', 'employee', 'asset', 'virtualMachine'];

    protected function fields(Request $request): array
    {
        $seat = $this->resource;

        return [
            'license' => $this->stub('license'),
            'holder' => match (true) {
                $seat->employee_id !== null => $this->stub('employee'),
                $seat->virtual_machine_id !== null => $this->stub('virtualMachine'),
                default => $this->stub('asset'),
            },
            'assigned_on' => $this->date($seat->assigned_on),
            'note' => $seat->note,
        ];
    }
}
