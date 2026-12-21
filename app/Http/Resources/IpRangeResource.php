<?php

namespace App\Http\Resources;

use App\Models\IpRange;
use Illuminate\Http\Request;

/**
 * A named range of addresses in a subnet, for /v1/subnets/{sub}/ranges.
 *
 * @property IpRange $resource
 */
class IpRangeResource extends PublicResource
{
    public const OBJECT = 'ip_range';

    public const WITH = ['subnet'];

    protected function fields(Request $request): array
    {
        return [
            'subnet' => $this->stub('subnet'),
            'name' => $this->resource->name,
            'start' => $this->resource->start_address,
            'end' => $this->resource->end_address,
            'note' => $this->resource->note,
        ];
    }
}
