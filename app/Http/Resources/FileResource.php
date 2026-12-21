<?php

namespace App\Http\Resources;

use App\Models\File;
use Illuminate\Http\Request;

/**
 * An uploaded file or a snippet, for /v1/files: what it is and its current version, never where it is stored or a
 * share link. `content_deleted_at` is set once its content was deleted in the app.
 *
 * @property File $resource
 */
class FileResource extends PublicResource
{
    public const OBJECT = 'file';

    public const WITH = ['currentVersion', 'createdBy', 'updatedBy', 'deletedBy'];

    public const INCLUDES = ['versions' => FileVersionResource::class];

    protected function fields(Request $request): array
    {
        $file = $this->resource;

        return [
            'kind' => $file->kind,
            'name' => $file->name,
            'description' => $file->description,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'current_version' => $this->stub('currentVersion'),
            'archived_at' => $this->time($file->archived_at),
            'content_deleted_at' => $this->time($file->content_deleted_at),
            'content_deleted_by' => $this->person('deletedBy'),
            'created_by' => $this->person('createdBy'),
            'updated_by' => $this->person('updatedBy'),
            'versions' => FileVersionResource::collection($this->whenLoaded('versions')),
        ];
    }
}
