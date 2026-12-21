<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** A client's flat list entry (a location, department or accessory): a name, archived rather than deleted. */
abstract class ListEntryResource extends PublicResource
{
    protected function fields(Request $request): array
    {
        return [
            'name' => $this->resource->getAttribute('name'),
            'archived_at' => $this->time($this->resource->getAttribute('archived_at')),
        ];
    }
}
