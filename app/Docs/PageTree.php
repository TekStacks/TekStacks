<?php

namespace App\Docs;

use App\Models\DocPage;
use App\Models\DocSpace;
use Illuminate\Database\Eloquent\Collection;

/** One space's page tree, read once, in reading order: a page's own pages come right after it. */
final class PageTree
{
    /** @var array<int, DocPage> every page of the tree, keyed by id, in reading order */
    private array $reading = [];

    /**
     * @param  Collection<int, DocPage>  $pages  the top level pages, the home page first, each with its `children`
     */
    private function __construct(
        public readonly DocSpace $space,
        public readonly Collection $pages,
    ) {
        $this->read($pages);
    }

    public static function load(DocSpace $space, bool $withArchived = false): self
    {
        return new self($space, DocPage::tree($withArchived, $space));
    }

    /**
     * The pages before and after $page in reading order. Both are null for a page the tree leaves out.
     *
     * @return array{previous: ?DocPage, next: ?DocPage}
     */
    public function around(DocPage $page): array
    {
        $pages = array_values($this->reading);
        $at = array_search($page->getKey(), array_keys($this->reading), true);

        return $at === false
            ? ['previous' => null, 'next' => null]
            : ['previous' => $pages[$at - 1] ?? null, 'next' => $pages[$at + 1] ?? null];
    }

    /**
     * The pages above $page, top first. A page above that the tree leaves out is read on its own.
     *
     * @return list<DocPage>
     */
    public function above(DocPage $page): array
    {
        $chain = [];
        while (($parent = $this->reading[$page->parent_id ?? 0] ?? null) !== null) {
            array_unshift($chain, $parent);
            $page = $parent;
        }

        return [...$page->ancestors(), ...$chain];
    }

    /** @return Collection<int, DocPage> the active pages right under $page */
    public function children(DocPage $page): Collection
    {
        return ($this->reading[$page->getKey()] ?? null)?->children ?? $page->children()->active()->get();
    }

    /**
     * Every page as its path ("Network / Cabling"), keyed by public id, in reading order. $except leaves out a page and
     * every page below it.
     *
     * @return array<string, string>
     */
    public function options(?DocPage $except = null): array
    {
        $options = [];
        foreach ($this->reading as $page) {
            $path = [...$this->above($page), $page];
            if ($except === null || ! collect($path)->contains(fn (DocPage $p) => $p->is($except))) {
                $options[$page->public_id] = implode(' / ', array_map(fn (DocPage $p) => $p->title, $path));
            }
        }

        return $options;
    }

    /** @param  Collection<int, DocPage>  $pages */
    private function read(Collection $pages): void
    {
        foreach ($pages as $page) {
            $this->reading[$page->getKey()] = $page;
            $this->read($page->children);
        }
    }
}
