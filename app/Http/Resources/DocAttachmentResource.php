<?php

namespace App\Http\Resources;

use App\Models\DocAttachment;
use Illuminate\Http\Request;

/**
 * An image or PDF uploaded into documentation, for /v1/docs/{doc}/attachments: what it is, never where it is stored.
 *
 * @property DocAttachment $resource
 */
class DocAttachmentResource extends PublicResource
{
    public const OBJECT = 'doc_attachment';

    public const WITH = ['uploadedBy', 'uploadedByToken'];

    protected function fields(Request $request): array
    {
        return [
            'name' => $this->resource->original_name,
            'mime_type' => $this->resource->mime_type,
            'size' => (int) $this->resource->size,
            'uploaded_by' => $this->person('uploadedBy') ?? $this->related('uploadedByToken')?->label(),
        ];
    }
}
