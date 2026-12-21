<?php

namespace App\Livewire\Files;

use App\Filament\Action;
use App\Files\DeleteFile;
use App\Files\FileStorage;
use App\Files\Languages;
use App\Files\SaveFile;
use App\Files\ShareLinks;
use App\Models\File;
use App\Models\FileShareOpen;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One file or snippet: its content where it is text, its versions, and its share links. */
#[Layout('layouts::tenant')]
class FileShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public File $file;

    public function shareAction(): Action
    {
        $current = fn () => app(ShareLinks::class)->current($this->file);

        return Action::make('share')->label(fn () => $current() ? 'New link' : 'Share')->color('gray')
            ->visible(fn () => auth()->user()->can('files.manage') && $this->file->archived_at === null)
            ->modalHeading(fn () => $current() ? 'Replace the share link' : 'Share this file')
            ->modalDescription(fn () => $current()
                ? 'The current link stops working and a new one takes its place.'
                : 'Anyone with the link can open this without signing in, until it expires or you turn it off.')
            ->schema([
                Select::make('expires')->label('Works for')->required()->default('7')
                    ->options(['1' => 'One day', '7' => 'A week', '30' => 'A month', 'never' => 'Until turned off']),
            ])
            ->action(function (array $data, ShareLinks $links) {
                $links->create(auth()->user(), $this->file, auth()->user(), $data['expires'] === 'never' ? null : now()->addDays((int) $data['expires']));
                Notification::make()->title('Share link ready')->body('Copy it from Sharing below.')->success()->send();
            });
    }

    public function turnOffAction(): Action
    {
        return Action::make('turnOff')->label('Turn off')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('files.manage'))
            ->requiresConfirmation()
            ->modalHeading('Turn the link off?')
            ->modalDescription('Anyone using it gets a not found page. You can make a new link at any time.')
            ->modalSubmitActionLabel('Turn off')
            ->action(function (array $arguments, ShareLinks $links) {
                $links->turnOff(auth()->user(), $this->file->shares()->where('public_id', $arguments['share'] ?? '')->firstOrFail(), auth()->user());
                Notification::make()->title('Link turned off')->success()->send();
            });
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')->label('Restore')->link()
            ->visible(fn () => auth()->user()->can('files.manage') && ! $this->file->isDeleted())
            ->requiresConfirmation()
            ->modalHeading('Restore this version?')
            ->modalDescription('It becomes the current version. The current one stays in the list.')
            ->modalSubmitActionLabel('Restore')
            ->action(function (array $arguments, SaveFile $save) {
                $save->restore(auth()->user(), $this->file, $this->file->versions()->where('public_id', $arguments['version'] ?? '')->firstOrFail(), auth()->user());
                $this->file->refresh();
                Notification::make()->title('Restored')->success()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('files.manage') && ! $this->file->isDeleted())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete this '.($this->file->isSnippet() ? 'snippet' : 'file').'?')
            ->modalDescription('The content of every version is removed for good and any share link stops working. The record, its versions list and its activity stay.')
            ->modalSubmitActionLabel('Delete')
            ->action(function (DeleteFile $delete) {
                $delete(auth()->user(), $this->file, auth()->user());
                Notification::make()->title('Deleted')->body('The content is gone. The record and its history stay under Deleted.')->success()->send();
                $this->redirectRoute('files.index');
            });
    }

    public function archive(SaveFile $save): void
    {
        $save->archive(auth()->user(), $this->file, $this->file->archived_at === null);
        Notification::make()->title($this->file->archived_at ? 'Archived' : 'Restored to the list')->success()->send();
    }

    /**
     * What to show as code: a snippet's parts, or a text upload's content.
     *
     * @return list<array{name: string, language: string, content: string}>
     */
    private function parts(): array
    {
        $version = $this->file->currentVersion;
        if ($version === null || $this->file->isDeleted()) {
            return [];
        }
        if ($this->file->isSnippet()) {
            return array_map(fn ($p) => [...$p, 'language' => Languages::valid($p['language'] ?? null)], $version->parts ?? []);
        }
        if (! $this->file->isEditableText()) {
            return [];
        }

        $content = app(FileStorage::class)->disk($version->storage, app(Tenancy::class)->tenant())->get($version->path);

        return [['name' => $this->file->name, 'language' => Languages::fromName($this->file->name), 'content' => (string) $content]];
    }

    public function render(): View
    {
        $this->file->loadMissing(['updatedBy', 'currentVersion', 'deletedBy']);

        return view('livewire.files.show', [
            'parts' => $this->parts(),
            'versions' => $this->file->versions()->with('user')->limit(50)->get(),
            'share' => app(ShareLinks::class)->current($this->file),
            'opens' => FileShareOpen::whereIn('file_share_id', $this->file->shares()->select('id'))->with('share')->orderByDesc('id')->limit(50)->get(),
        ])->title($this->file->name);
    }
}
