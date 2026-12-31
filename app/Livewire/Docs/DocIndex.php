<?php

namespace App\Livewire\Docs;

use App\Docs\PageAdditions;
use App\Docs\Search;
use App\Docs\Spaces;
use App\Filament\Action;
use App\Models\DocPage;
use App\Models\DocSpace;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The current client's documentation spaces and, to read, the company's own, each opening on its home page, the ones this
 * person starred first. Someone with docs.manage creates, edits, orders, archives and restores the client's here. With a search term in the address, the
 * results of App\Docs\Search instead, from every space or from the one the address names.
 */
#[Layout('layouts::tenant')]
#[Title('Documentation')]
class DocIndex extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** Whether the search takes in archived pages, and the list the archived spaces. */
    #[Url]
    public bool $archived = false;

    #[Url]
    public string $q = '';

    /** The public id of the space the search stays in; empty, or one that is not found, searches every space. */
    #[Url(as: 'space')]
    public string $in = '';

    public function createSpaceAction(): Action
    {
        return Action::make('createSpace')->label('New space')->color('gray')->modalSubmitActionLabel('Create')
            ->visible(fn () => $this->canManage())
            ->schema(self::fields())
            ->action(function (array $data, Spaces $spaces, Action $action) {
                try {
                    $space = $spaces->create(auth()->user(), $data['name'], $data['description'] ?? null, auth()->user());
                } catch (ValidationException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title($space->name.' created')->success()->send();
                $this->redirectRoute('docs.show', $space->homePage);
            });
    }

    public function editSpaceAction(): Action
    {
        return Action::make('editSpace')->label('Edit')->modalHeading('Edit space')->modalSubmitActionLabel('Save')
            ->icon('heroicon-o-pencil-square')->iconButton()->color('gray')->tooltip('Edit')
            ->visible(fn () => $this->canManage())
            ->schema(self::fields())
            ->fillForm(fn (array $arguments) => $this->ownSpace($arguments)->only(['name', 'description']))
            ->action(function (array $data, array $arguments, Spaces $spaces) {
                $spaces->update(auth()->user(), $this->ownSpace($arguments), $data['name'], $data['description'] ?? null, auth()->user());
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function archiveSpaceAction(): Action
    {
        return Action::make('archiveSpace')->label('Archive')->icon('heroicon-o-archive-box')->iconButton()->color('gray')->tooltip('Archive')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Archive '.$this->ownSpace($arguments)->name.'?')
            ->modalDescription(function (array $arguments) {
                $pages = $this->ownSpace($arguments)->pages()->active()->get();

                return implode(' ', [$pages->count() === 1
                    ? 'The space leaves this list, and its 1 page leaves search. Nothing is deleted, and restoring the space brings it back.'
                    : "The space leaves this list, and its {$pages->count()} pages leave search. Nothing is deleted, and restoring the space brings them back.",
                    ...self::archiveNotes($pages)]);
            })
            ->modalSubmitActionLabel('Archive')
            ->action(function (array $arguments, Spaces $spaces) {
                $spaces->archive(auth()->user(), $this->ownSpace($arguments));
                Notification::make()->title('Archived')->success()->send();
                $this->dispatch('spaces-changed');
            });
    }

    public function restoreSpaceAction(): Action
    {
        return Action::make('restoreSpace')->label('Restore')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Restore '.$this->ownSpace($arguments)->name.'?')
            ->modalDescription('It returns to the list with the pages archived with it. Pages archived before that stay archived.')
            ->modalSubmitActionLabel('Restore')
            ->action(function (array $arguments, Spaces $spaces) {
                $spaces->archive(auth()->user(), $this->ownSpace($arguments), false);
                Notification::make()->title('Restored')->success()->send();
                $this->dispatch('spaces-changed');
            });
    }

    /** Stars a space for this person, or takes the star off, as the button's `starred` argument says. */
    public function starSpaceAction(): Action
    {
        $starring = fn (array $arguments) => (bool) ($arguments['starred'] ?? true);

        return Action::make('starSpace')->iconButton()
            ->label(fn (array $arguments) => $starring($arguments) ? 'Star' : 'Unstar')
            ->tooltip(fn (array $arguments) => $starring($arguments) ? 'Star' : 'Unstar')
            ->icon(fn (array $arguments) => $starring($arguments) ? 'heroicon-o-star' : 'heroicon-s-star')
            ->color(fn (array $arguments) => $starring($arguments) ? 'gray' : 'warning')
            ->action(function (array $arguments, Spaces $spaces) use ($starring) {
                $space = $this->space($arguments);
                $spaces->star(auth()->user(), $space, $starring($arguments));
                $this->dispatch('space-starred', space: $space->public_id);
            });
    }

    /** The order everyone shares, whatever this person starred. */
    public function reorderSpacesAction(): Action
    {
        return Action::make('reorderSpaces')->label('Reorder')->modalHeading('Reorder spaces')->modalSubmitActionLabel('Save')->color('gray')
            ->modalDescription('This is the order everyone sees. Spaces a person starred still come first for them.')
            ->visible(fn () => $this->canManage() && DocSpace::active()->ownedHere()->count() > 1)
            ->fillForm(fn () => ['spaces' => DocSpace::active()->ownedHere()->inOrder()->get()->map(fn (DocSpace $space) => ['space' => $space->public_id, 'name' => $space->name])->all()])
            ->schema([
                Repeater::make('spaces')->hiddenLabel()->addable(false)->deletable(false)->reorderableWithButtons()
                    ->itemLabel(fn (array $state) => $state['name'] ?? null)->truncateItemLabel(false)
                    // Each item is only its header: the name and the buttons that move it.
                    ->collapsed(shouldMakeComponentCollapsible: false)
                    ->schema([Hidden::make('space'), Hidden::make('name')]),
            ])
            ->action(function (array $data, Spaces $spaces) {
                $order = array_column($data['spaces'], 'space');
                $spaces->reorder(auth()->user(), DocSpace::active()->ownedHere()->whereIn('public_id', $order)->get()
                    ->sortBy(fn (DocSpace $space) => array_search($space->public_id, $order, true))->values()->all());
                Notification::make()->title('Saved')->success()->send();
            });
    }

    /** @return list<TextInput|Textarea> */
    private static function fields(): array
    {
        return [
            TextInput::make('name')->required()->maxLength(255)->autofocus(),
            Textarea::make('description')->rows(2)->maxLength(255)->helperText('What it holds, in a sentence. It shows in the list of spaces.'),
        ];
    }

    /**
     * What packages add to Archive's confirmation, each once, after the titles of the pages it is about.
     *
     * @param  Collection<int, DocPage>  $pages
     * @return list<string>
     */
    private static function archiveNotes(Collection $pages): array
    {
        $titles = [];
        foreach ($pages as $page) {
            foreach (app(PageAdditions::class)->archiveNotes($page) as $note) {
                $titles[$note][] = $page->title;
            }
        }

        return array_map(fn (string $note, array $about) => implode(', ', $about).': '.$note, array_keys($titles), $titles);
    }

    private function canManage(): bool
    {
        return auth()->user()->can('docs.manage');
    }

    /** @param  array<string, mixed>  $arguments  what the button was drawn with, `space` the public id */
    private function space(array $arguments): DocSpace
    {
        return DocSpace::where('public_id', (string) ($arguments['space'] ?? ''))->firstOrFail();
    }

    /** @param  array<string, mixed>  $arguments  as for space(); one a client reads from the company is not found */
    private function ownSpace(array $arguments): DocSpace
    {
        return DocSpace::ownedHere()->where('public_id', (string) ($arguments['space'] ?? ''))->firstOrFail();
    }

    public function render(): View
    {
        if (trim($this->q) !== '') {
            $within = $this->in === '' ? null : DocSpace::where('public_id', $this->in)->first();

            return view('livewire.docs.index', [
                'search' => app(Search::class)($this->q, $this->archived, space: $within),
                'within' => $within,
                'choices' => DocSpace::where(fn ($q) => $q->active()->when($within !== null, fn ($q) => $q->orWhere('id', $within->getKey())))->ownedHereFirst()->orderBy('name')->get(),
            ]);
        }

        $archived = DocSpace::ownedHere()->whereNotNull('archived_at');
        $hasArchived = $this->canManage() && (clone $archived)->exists();

        return view('livewire.docs.index', [
            'search' => null,
            'within' => null,
            'choices' => null,
            'spaces' => DocSpace::active()->with('homePage:id,public_id')
                ->withCount(['pages' => fn ($q) => $q->active()])->withMax(['pages' => fn ($q) => $q->active()], 'updated_at')
                ->withExists(['stars as starred' => fn ($q) => $q->where('user_id', auth()->id())])
                ->withCasts(['pages_max_updated_at' => 'datetime'])->orderByDesc('starred')->ownedHereFirst()->inOrder()->get(),
            'hasArchived' => $hasArchived,
            'archivedSpaces' => $hasArchived && $this->archived
                ? $archived->with('homePage:id,public_id')->withCount(['pages' => fn ($q) => $q->where('archived_with_space', true)])->orderBy('name')->get()
                : collect(),
        ]);
    }
}
