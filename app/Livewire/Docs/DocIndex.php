<?php

namespace App\Livewire\Docs;

use App\Docs\Folders;
use App\Docs\Search;
use App\Filament\Action;
use App\Models\DocFolder;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The documentation library for the current client: its folders, then its pages, as a tree. With a search
 * term in the address, the results of App\Docs\Search instead.
 */
#[Layout('layouts::tenant')]
#[Title('Documentation')]
class DocIndex extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Url]
    public bool $archived = false;

    /** The search term; Include archived is $archived. */
    #[Url]
    public string $q = '';

    /** This folder: the public id of the folder the search is limited to, with every folder below it. */
    #[Url]
    public string $folder = '';

    /** A folder at the top of the library or inside another, through Folders. docs.manage, in one client only. */
    public function newFolderAction(): Action
    {
        return Action::make('newFolder')->label('New folder')->color('gray')
            ->visible(fn () => auth()->user()->can('docs.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
            ->modalHeading('New folder')
            ->schema([
                TextInput::make('name')->required()->maxLength(255)->autofocus(),
                Select::make('parent')->label('Inside')->placeholder('Top level')->searchable()
                    ->options(fn () => DocFolder::options())->publicIds(DocFolder::class),
            ])
            ->modalSubmitActionLabel('Create')
            ->action(function (array $data, Folders $folders) {
                $parent = filled($data['parent'] ?? null) ? DocFolder::findOrFail($data['parent']) : null;
                try {
                    $folders->create(auth()->user(), $data['name'], $parent);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $key) => ['mountedActions.0.data.'.$key => $m])->all());
                }
                Notification::make()->title('Folder created')->success()->send();
            });
    }

    public function render(): View
    {
        $scope = $this->folder !== '' ? DocFolder::where('public_id', $this->folder)->first() : null;
        $search = trim($this->q) !== '' ? app(Search::class)($this->q, $this->archived, folder: $scope) : null;

        return view('livewire.docs.index', [...DocFolder::library($this->archived), 'search' => $search, 'scope' => $search !== null ? $scope : null]);
    }
}
