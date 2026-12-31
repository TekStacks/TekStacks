<?php

namespace App\Docs;

use App\Filament\Action;
use App\Models\DocPage;
use Closure;

/**
 * What packages add to documentation pages: actions in a page's header, after Pin and before Archive; badges after its
 * Revisions link; badges beside its title in its space's page tree, read from the columns the package
 * names, which the tree loads; a sentence on Archive's confirmation; and the casts of the columns its own migration
 * adds to doc_pages. A package adds them from its service provider's boot():
 *
 *     $this->app->make(PageAdditions::class)
 *         ->action(fn (Closure $page) => Action::make('share')->label('Share')->color('gray')->action(...))
 *         ->badge(fn (DocPage $page) => $page->shared ? new PageBadge('Shared', route('widgets.show', $page)) : null)
 *         ->columns(['shared' => 'boolean'])
 *         ->listBadge(fn (DocPage $page) => $page->shared ? new PageBadge('Shared') : null, ['shared'])
 *         ->archiveNote(fn (DocPage $page) => $page->shared ? 'It is no longer shared.' : null);
 *
 * @api
 */
final class PageAdditions
{
    /** @var list<Closure(Closure(): DocPage): Action> */
    private array $actions = [];

    /** @var list<Closure(DocPage): ?PageBadge> */
    private array $badges = [];

    /** @var list<Closure(DocPage): ?PageBadge> */
    private array $listBadges = [];

    /** @var list<string> */
    private array $listColumns = [];

    /** @var list<Closure(DocPage): ?string> */
    private array $archiveNotes = [];

    /** @var array<string, string> */
    private array $columns = [];

    /**
     * An action on the page, built once for each page view and given a closure that returns the page (it is not set
     * yet when the action is built). Its name must be unique on the page; it hides itself with `visible()`. It is never
     * offered while a client reads the page from the company.
     */
    public function action(Closure $action): static
    {
        $this->actions[] = $action;

        return $this;
    }

    /** A badge on the page, or null where the page has none. */
    public function badge(Closure $badge): static
    {
        $this->badges[] = $badge;

        return $this;
    }

    /**
     * A badge beside the page's title in its space's page tree, or null where the page has none. Only
     * the tree's own columns and those named here are loaded, so name every doc_pages column the closure reads.
     *
     * @param  list<string>  $columns
     */
    public function listBadge(Closure $badge, array $columns = []): static
    {
        $this->listBadges[] = $badge;
        $this->listColumns = array_values(array_unique([...$this->listColumns, ...$columns]));

        return $this;
    }

    /**
     * Columns the package's own migration adds to doc_pages, with the cast each is read with (as Eloquent's casts()).
     * The package writes them; the core never fills them.
     *
     * @param  array<string, string>  $casts
     */
    public function columns(array $casts): static
    {
        $this->columns = [...$this->columns, ...$casts];

        return $this;
    }

    /** @return array<string, string> the casts of the columns packages add to doc_pages */
    public function columnCasts(): array
    {
        return $this->columns;
    }

    /** A sentence added to Archive's confirmation for the page, or null where there is nothing to add. */
    public function archiveNote(Closure $note): static
    {
        $this->archiveNotes[] = $note;

        return $this;
    }

    /**
     * @param  Closure(): DocPage  $page
     * @return list<Action>
     */
    public function actions(Closure $page): array
    {
        return array_map(fn (Closure $action) => $action($page), $this->actions);
    }

    /** @return list<PageBadge> */
    public function badges(DocPage $page): array
    {
        return array_values(array_filter(array_map(fn (Closure $badge) => $badge($page), $this->badges)));
    }

    /** @return list<PageBadge> */
    public function listBadges(DocPage $page): array
    {
        return array_values(array_filter(array_map(fn (Closure $badge) => $badge($page), $this->listBadges)));
    }

    /** @return list<string> the doc_pages columns the list badges read */
    public function listColumns(): array
    {
        return $this->listColumns;
    }

    /** @return list<string> */
    public function archiveNotes(DocPage $page): array
    {
        return array_values(array_filter(array_map(fn (Closure $note) => $note($page), $this->archiveNotes)));
    }
}
