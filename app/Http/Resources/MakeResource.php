<?php

namespace App\Http\Resources;

use App\Models\Manufacturer;
use Illuminate\Http\Request;

/**
 * A make, built in or the company's own, for GET /v1/makes (read only). `identifier_fields` are the keys its
 * equipment's `identifiers` take, with their labels.
 *
 * @property Manufacturer $resource
 */
class MakeResource extends PublicResource
{
    public const OBJECT = 'make';

    protected function fields(Request $request): array
    {
        $make = $this->resource;

        return [
            'name' => $make->name,
            'built_in' => $make->tenant_id === null,
            'identifier_fields' => (object) $make->identifierFields(),
            // A built in entry is hidden for this company rather than archived, so it has no archived_at.
            'archived' => $make->isArchivedHere(),
            'archived_at' => $this->time($make->archived_at),
        ];
    }
}
