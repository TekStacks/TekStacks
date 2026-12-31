<?php

namespace App\Http\Resources;

use App\Models\DocPage;
use Illuminate\Http\Request;

/**
 * A documentation page, for /v1/docs: its place in the tree (space, parent), whether it is pinned and its place
 * among its space's pinned pages (sort), and its Markdown body.
 *
 * @property DocPage $resource
 */
class DocPageResource extends PublicResource
{
    public const OBJECT = 'doc_page';

    public const WITH = ['space', 'parent', 'createdBy', 'updatedBy'];

    protected function fields(Request $request): array
    {
        $page = $this->resource;

        return [
            'title' => $page->title,
            'body' => $page->body,
            'space' => $this->stub('space'),
            'parent' => $this->stub('parent'),
            'pinned' => $page->pinned,
            'sort' => $page->sort,
            'archived_at' => $this->time($page->archived_at),
            'created_by' => $this->person('createdBy'),
            'updated_by' => $this->person('updatedBy'),
        ];
    }
}
