<?php

namespace App\Livewire\Docs;

use App\Docs\PageAdditions;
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
use Livewire\Component;

/**
 * One documentation page, rendered, with its place in the tree and the pages under it, and the actions and badges
 * packages add to it (PageAdditions).
 */
#[Layout('layouts::tenant')]
class DocShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public DocPage $page;

    /** @var list<string> the names of the actions packages added, in order */
    protected array $addedActions = [];

    public function archiveAction(): Action
    {
        return Action::make('archive')->label(fn () => $this->page->archived_at ? 'Unarchive' : 'Archive')->color('gray')
            ->visible(fn () => auth()->user()->can('docs.manage'))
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

    /** Files this page, with its subpages, in another folder of its client or at the top level. Not on a subpage. */
    public function moveAction(): Action
    {
        return MoveAction::page(Action::make('move')->label('Move')->color('gray'), fn () => $this->page);
    }

    /** Pins this page to the tree's Pinned section for everyone in its client. */
    public function pinAction(): Action
    {
        return PinAction::make(Action::make('pin')->label('Pin')->color('gray'), fn () => $this->page);
    }

    public function unpinAction(): Action
    {
        return PinAction::make(Action::make('unpin')->label('Unpin')->color('gray'), fn () => $this->page, false);
    }

    /** Builds what packages add to the page (PageAdditions) before Filament resolves a mounted action. */
    public function boot(PageAdditions $additions): void
    {
        $this->addedActions = array_map(fn (Action $action) => $this->cacheAction($action)->getName(), $additions->actions(fn () => $this->page));
    }

    public function render(): View
    {
        $this->page->loadMissing(['updatedBy', 'children' => fn ($q) => $q->active()]);

        return view('livewire.docs.show', [
            'addedActions' => $this->addedActions,
            'badges' => app(PageAdditions::class)->badges($this->page),
        ])->title($this->page->title);
    }
}
