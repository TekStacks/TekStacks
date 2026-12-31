<?php

namespace App\Livewire\Docs;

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

/** Every saved version of a page, newest first; any one can be viewed and restored. */
#[Layout('layouts::tenant')]
class DocHistory extends Component implements HasActions, HasSchemas
{
    use DropsPages;
    use InteractsWithActions;
    use InteractsWithSchemas;

    public DocPage $page;

    #[Url]
    public ?string $revision = null;

    public function restoreAction(): Action
    {
        return Action::make('restore')->label('Restore this version')
            ->visible(fn () => auth()->user()->can('docs.manage') && $this->page->readFrom() === null)
            ->requiresConfirmation()
            ->modalHeading('Restore this version?')
            ->modalDescription('It becomes the current page. The page as it is now stays in its revisions.')
            ->modalSubmitActionLabel('Restore')
            ->action(function (array $arguments, SavePage $save) {
                $chosen = $this->page->revisions()->where('public_id', $arguments['revision'] ?? '')->firstOrFail();
                $save->restore(auth()->user(), $this->page, $chosen, auth()->user());
                Notification::make()->title('Restored')->success()->send();
                $this->redirectRoute('docs.show', $this->page);
            });
    }

    public function render(): View
    {
        $revisions = $this->page->revisions()->with('user')->get(['id', 'public_id', 'doc_page_id', 'title', 'user_id', 'note', 'created_at']);
        $shown = $this->revision ? $this->page->revisions()->where('public_id', $this->revision)->first() : null;

        return view('livewire.docs.history', ['revisions' => $revisions, 'shown' => $shown])->title('Revisions of '.$this->page->title);
    }
}
