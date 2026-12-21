<?php

namespace App\Livewire\Docs;

use App\Docs\Folders;
use App\Filament\Action;
use App\Models\DocFolder;
use App\Models\DocPage;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One documentation folder, opened like a directory: its folders, then its pages, each A to Z. With
 * docs.manage: New page here, New folder inside it, Rename, Move and Remove, each written through Folders, and Move, Pin
 * and Unpin on each top page's row, through SavePage.
 */
#[Layout('layouts::tenant')]
class DocFolderShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public DocFolder $folder;

    private function canManage(): bool
    {
        return auth()->user()->can('docs.manage');
    }

    /** Shows a write's refusal on the action's field, as the modal's error. */
    private function onField(callable $write): mixed
    {
        try {
            return $write();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $key) => ['mountedActions.0.data.'.$key => $m])->all());
        }
    }

    public function newFolderAction(): Action
    {
        return Action::make('newFolder')->label('New folder')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalHeading(fn () => 'New folder in '.$this->folder->name)
            ->schema([TextInput::make('name')->required()->maxLength(255)->autofocus()])
            ->modalSubmitActionLabel('Create')
            ->action(function (array $data, Folders $folders) {
                $this->onField(fn () => $folders->create(auth()->user(), $data['name'], $this->folder));
                Notification::make()->title('Folder created')->success()->send();
            });
    }

    public function renameAction(): Action
    {
        return Action::make('rename')->label('Rename')->color('gray')
            ->visible(fn () => $this->canManage())
            ->modalHeading('Rename this folder')
            ->fillForm(fn () => ['name' => $this->folder->name])
            ->schema([TextInput::make('name')->required()->maxLength(255)->autofocus()])
            ->modalSubmitActionLabel('Rename')
            ->action(function (array $data, Folders $folders) {
                $this->onField(fn () => $folders->rename(auth()->user(), $this->folder, $data['name']));
                Notification::make()->title('Folder renamed')->success()->send();
            });
    }

    public function moveAction(): Action
    {
        return MoveAction::folder(Action::make('move')->label('Move')->color('gray'), fn () => $this->folder);
    }

    /** Move on a top page's row; subpage rows have none, since they follow their top page. */
    public function movePageAction(): Action
    {
        return MoveAction::page(
            Action::make('movePage')->label('Move')->icon('heroicon-o-arrow-right-circle')->iconButton()->color('gray')->tooltip('Move'),
            fn (array $arguments) => $this->rowPage($arguments),
        );
    }

    /** Pin and Unpin on a page's row. */
    public function pinPageAction(): Action
    {
        return PinAction::make(
            Action::make('pinPage')->label('Pin')->icon('heroicon-o-bookmark')->iconButton()->color('gray')->tooltip('Pin'),
            fn (array $arguments) => $this->rowPage($arguments),
        );
    }

    public function unpinPageAction(): Action
    {
        return PinAction::make(
            Action::make('unpinPage')->label('Unpin')->icon('heroicon-o-bookmark-slash')->iconButton()->color('gray')->tooltip('Unpin'),
            fn (array $arguments) => $this->rowPage($arguments),
            false,
        );
    }

    /** The page of this folder an action's row names, or null. */
    private function rowPage(array $arguments): ?DocPage
    {
        return DocPage::where('folder_id', $this->folder->getKey())->where('public_id', (string) ($arguments['page'] ?? ''))->first();
    }

    public function removeAction(): Action
    {
        return Action::make('remove')->label('Remove')->color('danger')->outlined()
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading('Remove this folder?')
            ->modalDescription('Only an empty folder can be removed: no pages, archived ones included, and no folders.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (Folders $folders) {
                $parent = $this->folder->parent;
                try {
                    $folders->remove(auth()->user(), $this->folder);
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }
                Notification::make()->title('Folder removed')->success()->send();
                $this->redirect($parent ? route('docs.folders.show', $parent) : route('docs.index'));
            });
    }

    public function render(): View
    {
        return view('livewire.docs.folder', [
            'ancestors' => $this->ancestors(),
            'folders' => DocFolder::where('parent_id', $this->folder->getKey())->orderBy('name')->get(['id', 'public_id', 'name']),
            'pages' => DocPage::tree()->where('folder_id', $this->folder->getKey())->values(),
        ])->title($this->folder->name);
    }

    /** The folders above this one, top first, for the breadcrumb. */
    private function ancestors(): array
    {
        $ancestors = [];
        $seen = [$this->folder->getKey() => true];
        for ($parent = $this->folder->parent; $parent !== null && ! isset($seen[$parent->getKey()]); $parent = $parent->parent) {
            $seen[$parent->getKey()] = true;
            array_unshift($ancestors, $parent);
        }

        return $ancestors;
    }
}
