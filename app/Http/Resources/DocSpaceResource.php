<?php

namespace App\Http\Resources;

use App\Models\DocSpace;
use Illuminate\Http\Request;

/**
 * A documentation space, for /v1/docs/spaces: its name, description and home page.
 *
 * @property DocSpace $resource
 */
class DocSpaceResource extends PublicResource
{
    public const OBJECT = 'doc_space';

    public const WITH = ['homePage'];

    protected function fields(Request $request): array
    {
        $space = $this->resource;

        return [
            'name' => $space->name,
            'description' => $space->description,
            'home_page' => $this->stub('homePage'),
            'archived_at' => $this->time($space->archived_at),
        ];
    }
}
