<?php

namespace App\Http\Resources;

use App\Models\PrivateNetwork;
use Illuminate\Http\Request;

/**
 * A private network, an MPLS or VPLS network its circuits run into, for /v1/private-networks. Each circuit on it names it
 * as `private_network`.
 *
 * @property PrivateNetwork $resource
 */
class PrivateNetworkResource extends PublicResource
{
    public const OBJECT = 'private_network';

    protected function fields(Request $request): array
    {
        return ['name' => $this->resource->name, 'kind' => $this->resource->kind, 'notes' => $this->resource->notes];
    }
}
