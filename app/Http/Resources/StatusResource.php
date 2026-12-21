<?php

namespace App\Http\Resources;

use App\Models\Status;
use Illuminate\Http\Request;

/**
 * One of the company's equipment statuses, for GET /v1/statuses (read only). `role` is `available`, `assigned`,
 * `disposed` or null for a plain label.
 *
 * @property Status $resource
 */
class StatusResource extends PublicResource
{
    public const OBJECT = 'status';

    protected function fields(Request $request): array
    {
        return [
            'name' => $this->resource->name,
            'color' => $this->resource->color,
            'role' => $this->resource->role,
            'sort' => (int) $this->resource->sort,
            'archived_at' => $this->time($this->resource->archived_at),
        ];
    }
}
