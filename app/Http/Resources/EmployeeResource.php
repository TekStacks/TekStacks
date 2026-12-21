<?php

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Someone equipment and seats are given to, for GET /v1/employees. `status` is `current` or `left`; `source` says
 * whether a directory sync owns the record (an edit it owns is overwritten at the next sync). `equipment` (what they
 * hold now), `seats` and `checklists` appear when included; the endpoint checks each one's permission and feature.
 *
 * @property Employee $resource
 */
class EmployeeResource extends PublicResource
{
    public const OBJECT = 'employee';

    public const WITH = ['location', 'department'];

    public const INCLUDES = ['equipment' => AssetResource::class, 'seats' => SeatResource::class, 'checklists' => ChecklistResource::class];

    protected function fields(Request $request): array
    {
        $employee = $this->resource;

        return [
            'name' => $employee->name,
            'email' => $employee->email,
            'status' => $employee->account_enabled ? 'current' : 'left',
            'location' => $this->stub('location'),
            'department' => $this->stub('department'),
            'job_title' => $employee->job_title,
            'phone' => $employee->phone,
            'mobile' => $employee->mobile,
            'extension' => $employee->extension,
            'is_contractor' => (bool) $employee->is_contractor,
            'source' => $employee->source,
            'synced_at' => $this->time($employee->synced_at),
            'equipment' => AssetResource::collection($this->whenLoaded('equipment')),
            'seats' => SeatResource::collection($this->whenLoaded('seats')),
            'checklists' => ChecklistResource::collection($this->whenLoaded('checklists')),
        ];
    }
}
