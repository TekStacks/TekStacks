<?php

namespace App\Docs;

use App\Models\DocPage;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where pages sit: the space and the pages above each one, top first ("Printers / Supplies / Toner"), after the company's
 * name when a client reads the page from the company ("Summit IT / Printers / Toner").
 */
final class PagePlaces
{
    /**
     * Reads the parents one level at a time, for every page at once.
     *
     * @param  Collection<int, DocPage>  $pages  each with its `space_id` and `parent_id`
     * @return array<int, string> keyed by the page's key
     */
    public static function of(Collection $pages): array
    {
        $pages->loadMissing('space:id,public_id,organization_id,name');

        $known = [];
        $wanted = $pages->pluck('parent_id');
        while (($wanted = $wanted->filter()->unique()->diff(array_keys($known)))->isNotEmpty()) {
            $parents = DocPage::query()->whereKey($wanted->values())->get(['id', 'parent_id', 'title']);
            $known += $parents->keyBy('id')->all() + $wanted->mapWithKeys(fn (int $id) => [$id => null])->all();
            $wanted = $parents->pluck('parent_id');
        }

        return $pages->mapWithKeys(function (DocPage $page) use ($known) {
            $above = [];
            for ($parent = $known[$page->parent_id ?? 0] ?? null; $parent !== null && ! isset($above[$parent->getKey()]); $parent = $known[$parent->parent_id ?? 0] ?? null) {
                $above[$parent->getKey()] = $parent->title;
            }

            return [$page->getKey() => implode(' / ', [...array_filter([$page->space->readFrom()?->name]), $page->space->name, ...array_reverse($above)])];
        })->all();
    }
}
