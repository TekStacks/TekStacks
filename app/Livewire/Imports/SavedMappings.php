<?php

namespace App\Livewire\Imports;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Imports\ImportMappings;
use App\Imports\RecordTypes;
use App\Models\ImportMapping;
use App\Support\RowActions;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The company's saved column mappings, each offered on the next spreadsheet upload of its record type: renamed or
 * deleted here. Needs imports.run.
 */
class SavedMappings extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function mount(): void
    {
        $this->authorize('imports.run');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ImportMapping::query())
            ->heading('Saved mappings')
            ->description('Offered when you map the columns of an upload. Save one from that step.')
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Name')->sortable(),
                TextColumn::make('record_type')->label('Record')->formatStateUsing(fn (string $state) => RecordTypes::get($state)['label']),
                TextColumn::make('updated_at')->label('Saved')->since()->visibleFrom('md'),
            ])
            ->recordActions(RowActions::icons([
                Action::make('rename')->label('Rename')->icon('heroicon-o-pencil-square')->color('gray')
                    ->schema([TextInput::make('name')->label('Name')->required()->maxLength(100)])
                    ->fillForm(fn (ImportMapping $mapping) => ['name' => $mapping->name])
                    ->action(function (ImportMapping $mapping, array $data, ImportMappings $mappings) {
                        try {
                            $mappings->rename(auth()->user(), $mapping, $data['name']);
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(['mountedActions.0.data.name' => $e->errors()['name'] ?? collect($e->errors())->flatten()->all()]);
                        }
                        Notification::make()->title('Renamed')->success()->send();
                    }),
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (ImportMapping $mapping) => "Delete {$mapping->name}?")
                    ->modalDescription('It is no longer offered on uploads. Imports already made with it stay as they are.')
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (ImportMapping $mapping, ImportMappings $mappings) {
                        $mappings->delete(auth()->user(), $mapping);
                        Notification::make()->title('Deleted')->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No saved mappings')
            ->emptyStateDescription('Save one when you map the columns of an upload.');
    }

    /** Lists a mapping just saved from the upload step. */
    #[On('import-mapping-saved')]
    public function refreshList(): void {}

    public function render(): View
    {
        return view('livewire.imports.saved-mappings');
    }
}
