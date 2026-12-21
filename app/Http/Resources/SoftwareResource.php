<?php

namespace App\Http\Resources;

use App\Models\Software;
use Illuminate\Http\Request;

/**
 * A piece of software the company licenses, for GET /v1/software. `licenses` appears when included.
 *
 * @property Software $resource
 */
class SoftwareResource extends PublicResource
{
    public const OBJECT = 'software';

    public const INCLUDES = ['licenses' => LicenseResource::class];

    public const COUNTS = ['licenses'];

    protected function fields(Request $request): array
    {
        $software = $this->resource;

        return [
            'name' => $software->name,
            'publisher' => $software->publisher,
            'category' => $software->category,
            'notes' => $software->notes,
            'license_count' => $this->counted('licenses'),
            'licenses' => LicenseResource::collection($this->whenLoaded('licenses')),
        ];
    }
}
