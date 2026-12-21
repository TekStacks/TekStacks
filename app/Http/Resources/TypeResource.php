<?php

namespace App\Http\Resources;

use App\Models\AssetType;
use Illuminate\Http\Request;

/**
 * An equipment type, built in or the company's own, for GET /v1/types (read only). `spec_fields` are the keys its
 * equipment's `specs` take, with their labels.
 *
 * @property AssetType $resource
 */
class TypeResource extends PublicResource
{
    public const OBJECT = 'type';

    protected function fields(Request $request): array
    {
        $type = $this->resource;

        return [
            'name' => $type->name,
            'key' => $type->key,
            'built_in' => $type->tenant_id === null,
            'spec_fields' => (object) $type->specFields(),
            // A built in entry is hidden for this company rather than archived, so it has no archived_at.
            'archived' => $type->isArchivedHere(),
            'archived_at' => $this->time($type->archived_at),
        ];
    }
}
