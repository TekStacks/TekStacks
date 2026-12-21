<?php

namespace App\Http\Resources;

use App\Models\PublishedService;
use Illuminate\Http\Request;

/**
 * What a circuit publishes, for /v1/published-services: a NAT or direct row, a VPN peer or the gateway, with its
 * external address, the internal address or host it reaches (tracked or not) and its ports.
 *
 * @property PublishedService $resource
 */
class PublishedServiceResource extends PublicResource
{
    public const OBJECT = 'published_service';

    public const WITH = ['circuit.vendor', 'asset'];

    protected function fields(Request $request): array
    {
        $service = $this->resource;

        return [
            'circuit' => $this->stub('circuit'),
            'name' => $service->name,
            'kind' => $service->kind,
            'external_address' => $service->external_address,
            'internal_address' => $service->internal_address,
            'ports' => $service->ports,
            'equipment' => $this->stub('asset'),
            'notes' => $service->notes,
        ];
    }
}
