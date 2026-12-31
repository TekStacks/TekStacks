<?php

namespace App\Livewire\Docs;

use App\Docs\Markdown;
use App\Docs\PageAdditions;
use App\Docs\PageTree;
use App\Docs\References;
use App\Docs\SavePage;
use App\Filament\Action;
use App\Models\DocPage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One documentation page, rendered, with the list of its headings, its place in its space's tree, the pages under it and
 * the pages before and after it, on a home page the pinned pages, and the actions and badges packages add to it (PageAdditions).
 */
#[Layout('layouts::tenant')]
class DocShow extends Component implements HasActions, HasSchemas
{
    use DropsPages;
    use InteractsWithActions;
    use InteractsWithSchemas;

    public DocPage $page;

    /** Whether the tree lists archived pages too. */
    #[Url]
    public bool $archived = false;

    /** @var list<string> the names of the actions packages added, in order */
    protected array $addedActions = [];

    public function archiveAction(): Action
    {
        return $this->unlessReadOnly(Action::make('archive'))->label(fn () => $this->page->archived_at ? 'Unarchive' : 'Archive')->color('gray')
            ->visible(fn () => auth()->user()->can('docs.manage') && ! $this->page->isHome() && $this->page->space->archived_at === null)
            ->requiresConfirmation()
            ->modalHeading(fn () => $this->page->archived_at ? 'Put this page back in the library?' : 'Archive this page?')
            ->modalDescription(fn () => $this->page->archived_at ? null : implode(' ', ['It leaves the library and search. Its revisions are kept and it can be put back.',
                ...app(PageAdditions::class)->archiveNotes($this->page)]))
            ->modalSubmitActionLabel(fn () => $this->page->archived_at ? 'Unarchive' : 'Archive')
            ->action(function (SavePage $save) {
                $save->archive(auth()->user(), $this->page, $this->page->archived_at === null);
                Notification::make()->title($this->page->archived_at ? 'Archived' : 'Restored to the library')->success()->send();
            });
    }

    /** Sends this page, with the pages below it, to another space or under another page. */
    public function moveAction(): Action
    {
        return MoveAction::make($this->unlessReadOnly(Action::make('move'))->label('Move')->color('gray'), fn () => $this->page);
    }

    /** Lists this page on its space's home page, for everyone who reads it. */
    public function pinAction(): Action
    {
        return PinAction::make($this->unlessReadOnly(Action::make('pin'))->label('Pin')->color('gray'), fn () => $this->page);
    }

    public function unpinAction(): Action
    {
        return PinAction::make($this->unlessReadOnly(Action::make('unpin'))->label('Unpin')->color('gray'), fn () => $this->page, false);
    }

    /** Hides an action, which also refuses to run it, while a client reads the page from the company. */
    private function unlessReadOnly(Action $action): Action
    {
        return $action->hidden(fn () => $this->page->readFrom() !== null);
    }

    /** Builds what packages add to the page (PageAdditions) before Filament resolves a mounted action. */
    public function boot(PageAdditions $additions): void
    {
        $this->addedActions = array_map(fn (Action $action) => $this->cacheAction($this->unlessReadOnly($action))->getName(), $additions->actions(fn () => $this->page));
    }

    public function render(): View
    {
        $this->page->loadMissing('updatedBy');
        $space = $this->page->space;
        $home = (int) $space->home_page_id === (int) $this->page->getKey();
        $tree = PageTree::load($space);
        $children = $tree->children($this->page);
        if ($home && blank($this->page->body)) {
            $children = $children->concat($tree->pages->reject(fn (DocPage $page) => $page->is($this->page)));
        }
        ['html' => $body, 'headings' => $headings] = Markdown::page($this->page->body, References::resolverFor($this->page));

        return view('livewire.docs.show', [
            'addedActions' => $this->addedActions,
            'body' => $body,
            'headings' => $headings,
            'space' => $space,
            'home' => $home,
            'owner' => $this->page->readFrom(),
            'tree' => $this->archived ? PageTree::load($space, true) : $tree,
            'above' => $tree->above($this->page),
            'pinned' => $home ? $space->pinnedPages()->get(['id', 'public_id', 'title']) : collect(),
            'children' => $children,
            'steps' => $tree->around($this->page),
            'badges' => app(PageAdditions::class)->badges($this->page),
        ])->title($this->page->title);
    }
}
