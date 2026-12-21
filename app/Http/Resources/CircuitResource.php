<?php

namespace App\Http\Resources;

use App\Models\Circuit;
use App\Models\PublishedService;
use Illuminate\Http\Request;

/**
 * A provider circuit (internet, MPLS, point to point, dark fiber, cellular), for /v1/circuits, with its A and Z ends.
 * `circuit_id` is the provider's reference, not a key; `subnet` is its IP block, the subnet holding its public
 * addresses; `upstream` is the circuit it reaches the internet through. `published_services` lists what it publishes,
 * each also at /v1/published-services.
 *
 * @property Circuit $resource
 */
class CircuitResource extends PublicResource
{
    public const OBJECT = 'circuit';

    public const WITH = ['vendor', 'aLocation', 'aAsset', 'zLocation', 'zAsset', 'subnet', 'upstream', 'publishedServices.asset'];

    protected function fields(Request $request): array
    {
        $circuit = $this->resource;

        return [
            'vendor' => $this->stub('vendor'),
            'circuit_id' => $circuit->circuit_id,
            'secondary_circuit_id' => $circuit->secondary_circuit_id,
            'kind' => $circuit->kind,
            'speed' => $circuit->speed,
            'cellular' => ['line_number' => $circuit->line_number, 'imei' => $circuit->imei, 'sim_iccid' => $circuit->sim_iccid],
            'status' => $circuit->status,
            'a' => ['location' => $this->stub('aLocation'), 'equipment' => $this->stub('aAsset')],
            'z' => ['location' => $this->stub('zLocation'), 'equipment' => $this->stub('zAsset')],
            'support_phone' => $circuit->support_phone,
            'account_number' => $circuit->account_number,
            'billing_account_number' => $circuit->billing_account_number,
            'internal_account_number' => $circuit->internal_account_number,
            'subnet' => $this->stub('subnet'),
            'upstream' => $this->stub('upstream'),
            'published_services' => $circuit->publishedServices->map(fn (PublishedService $service) => [
                'id' => $service->public_id, 'name' => $service->name, 'kind' => $service->kind, 'external_address' => $service->external_address,
                'internal_address' => $service->internal_address, 'ports' => $service->ports,
                'equipment' => $service->asset ? self::stubFor($service->asset) : null,
            ])->values()->all(),
            'monthly_cost' => $circuit->monthly_cost,
            'installed_on' => $this->date($circuit->installed_on),
            'notes' => $circuit->notes,
        ];
    }
}
