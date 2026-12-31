<?php

namespace App\Http\Resources;

use App\Docs\PageTree;
use App\Models\DocPage;
use App\Models\DocSpace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * One documentation space with its page tree: the active pages in order, the home page first, each with the pages under
 * it.
 *
 * @property DocSpace $resource
 */
class DocSpaceTreeResource extends DocSpaceResource
{
    protected static function prepare(Collection $models): void
    {
        $models->each(fn (DocSpace $space) => $space->setRelation('tree', PageTree::load($space)->pages));
    }

    protected function fields(Request $request): array
    {
        return [...parent::fields($request), 'pages' => self::nodes($this->related('tree'))];
    }

    /**
     * @param  Collection<int, DocPage>  $pages
     * @return list<array{id: string, title: string, pages: array<int, mixed>}>
     */
    private static function nodes(Collection $pages): array
    {
        return array_values($pages->map(fn (DocPage $page) => ['id' => $page->public_id, 'title' => $page->title, 'pages' => self::nodes($page->children)])->all());
    }
}
