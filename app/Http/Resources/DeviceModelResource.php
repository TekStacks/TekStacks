<?php

namespace App\Http\Resources;

use App\Models\DeviceModel;
use App\Tenancy\Tenancy;
use Illuminate\Http\Request;

/**
 * A device library entry the company may see, for GET /v1/device-library (read only): make, model, type, rack size,
 * ports and power. `own` is an entry the company added that is not in the shared library. Submission and review
 * details stay out.
 *
 * @property DeviceModel $resource
 */
class DeviceModelResource extends PublicResource
{
    public const OBJECT = 'device_model';

    protected function fields(Request $request): array
    {
        $device = $this->resource;
        $tenancy = app(Tenancy::class);

        return [
            'make' => $device->make,
            'model' => $device->model,
            'part_number' => $device->part_number,
            'type' => $device->type_key,
            'rack' => ['u_height' => $device->u_height, 'full_depth' => (bool) $device->full_depth, 'airflow' => $device->airflow],
            'ports' => array_map(fn (array $run) => array_intersect_key($run, array_flip(['count', 'kind', 'speed', 'poe'])), $device->port_runs ?? []),
            'power' => ['poe_budget_w' => $device->poe_budget_w, 'max_draw_w' => $device->max_draw_w, 'typical_draw_w' => $device->typical_draw_w],
            'weight_kg' => $device->weight_kg,
            'specs' => (object) ($device->specs ?? []),
            'datasheet_url' => $device->datasheet_url,
            'own' => ! $device->isListed() && $tenancy->initialized() && (int) $device->added_by_company_id === (int) $tenancy->tenant()->getKey(),
            'verified_at' => $this->time($device->verified_at),
        ];
    }
}
