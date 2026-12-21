<?php

namespace App\Http\Resources;

use App\Models\Lag;
use Illuminate\Http\Request;

/**
 * A link aggregation group on a piece of equipment, for /v1/equipment/{ast}/lags, with its member ports.
 *
 * @property Lag $resource
 */
class LagResource extends PublicResource
{
    public const OBJECT = 'lag';

    public const WITH = ['asset', 'ports'];

    protected function fields(Request $request): array
    {
        return [
            'equipment' => $this->stub('asset'),
            'name' => $this->resource->name,
            'protocol' => $this->resource->protocol,
            'note' => $this->resource->note,
            'ports' => $this->stubs('ports'),
        ];
    }
}
