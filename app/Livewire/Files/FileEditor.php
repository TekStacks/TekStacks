<?php

namespace App\Livewire\Files;

use App\Files\FileStorage;
use App\Files\Languages;
use App\Files\SaveFile;
use App\Models\File;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\CodeEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Writing text: a snippet (new or existing, one or more parts) or a text upload opened in the code
 * editor. Every save is a new version. Needs files.manage.
 */
#[Layout('layouts::tenant')]
class FileEditor extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public ?File $file = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(?File $file = null): void
    {
        $this->file = $file?->exists ? $file : null;
        abort_if($this->file !== null && ($this->file->isDeleted() || (! $this->file->isSnippet() && ! $this->file->isEditableText())), 404);

        if ($this->file === null && app(Tenancy::class)->viewingAllOrganizations()) {
            Notification::make()->title('Pick a client in the switcher first')->warning()->send();
            $this->redirectRoute('files.index');

            return;
        }

        $version = $this->file?->currentVersion;
        $this->form->fill(match (true) {
            $this->file === null => ['parts' => [['name' => 'script.ps1', 'language' => 'powershell', 'content' => '']]],
            $this->file->isSnippet() => ['name' => $this->file->name, 'description' => $this->file->description, 'parts' => $version?->parts ?? []],
            default => ['content' => (string) app(FileStorage::class)->disk($version->storage, app(Tenancy::class)->tenant())->get($version->path)],
        });
    }

    private function isSnippet(): bool
    {
        return $this->file === null || $this->file->isSnippet();
    }

    public function form(Schema $schema): Schema
    {
        if (! $this->isSnippet()) {
            return $schema->statePath('data')->components([
                CodeEditor::make('content')->hiddenLabel()->language(Languages::editor(Languages::fromName($this->file->name))),
            ]);
        }

        return $schema->statePath('data')->components([
            Grid::make(2)->schema([
                TextInput::make('name')->label('Snippet name')->required()->maxLength(255)->autofocus(),
                Textarea::make('description')->rows(1)->maxLength(2000),
            ]),
            Repeater::make('parts')->label('Files in this snippet')->addActionLabel('Add another file')->minItems(1)->reorderable()
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('name')->label('File name')->required()->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, callable $set, Get $get) => $get('language') === 'plaintext' || blank($get('language')) ? $set('language', Languages::fromName($state)) : null),
                        Select::make('language')->options(Languages::ALL)->default('plaintext')->required()->live(),
                    ]),
                    CodeEditor::make('content')->hiddenLabel()->language(fn (Get $get) => Languages::editor($get('language'))),
                ]),
        ]);
    }

    public function save(SaveFile $save)
    {
        $data = $this->form->getState();

        $file = $this->isSnippet()
            ? $save->snippet(auth()->user(), $this->file, $data['name'], $data['description'] ?? null, array_map(fn ($p) => [...$p, 'language' => Languages::valid($p['language'] ?? null)], array_values($data['parts'] ?? [])), auth()->user())
            : $save->text(auth()->user(), $this->file, (string) ($data['content'] ?? ''), auth()->user());

        Notification::make()->title('Saved')->success()->send();

        return redirect()->route('files.show', $file);
    }

    public function render(): View
    {
        return view('livewire.files.editor')->title($this->file ? 'Edit '.$this->file->name : 'New snippet');
    }
}
