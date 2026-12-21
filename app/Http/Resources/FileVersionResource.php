<?php

namespace App\Http\Resources;

use App\Models\FileVersion;
use Illuminate\Http\Request;

/**
 * One version of a file, for /v1/files/{fil}/versions: its metadata only. The bytes, or a snippet's parts, come from
 * the download endpoint; where it is stored never leaves.
 *
 * @property FileVersion $resource
 */
class FileVersionResource extends PublicResource
{
    public const OBJECT = 'file_version';

    public const WITH = ['file', 'user'];

    protected function fields(Request $request): array
    {
        $version = $this->resource;

        return [
            'file' => $this->stub('file'),
            'name' => $version->original_name,
            'mime_type' => $version->mime_type,
            'size' => $version->size,
            'note' => $version->note,
            'uploaded_by' => $this->person('user'),
        ];
    }
}
