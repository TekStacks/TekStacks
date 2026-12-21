<?php

namespace App\Http\Resources;

use App\Models\DocPageRevision;
use Illuminate\Http\Request;

/**
 * One saved revision of a documentation page, for /v1/docs/{doc}/revisions. `by` is the name of who saved it, as
 * text: users are not records in the API.
 *
 * @property DocPageRevision $resource
 */
class DocRevisionResource extends PublicResource
{
    public const OBJECT = 'doc_revision';

    public const WITH = ['page', 'user'];

    protected function fields(Request $request): array
    {
        $revision = $this->resource;

        return [
            'page' => $this->stub('page'),
            'title' => $revision->title,
            'body' => $revision->body,
            'note' => $revision->note,
            'by' => $this->person('user'),
        ];
    }
}
