<?php

namespace App\Http\Resources;

use App\Models\ChangeFile;
use Illuminate\Http\Request;

/**
 * A file attached to a change with its role (before, after, other). The link has no public id of its own; it is only
 * ever listed under its change.
 *
 * @property ChangeFile $resource
 */
class ChangeFileResource extends PublicResource
{
    public const OBJECT = 'change_file';

    public const WITH = ['file'];

    protected function fields(Request $request): array
    {
        return [
            'file' => $this->stub('file'),
            'role' => $this->resource->role,
        ];
    }
}
