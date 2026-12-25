<?php

namespace App\Livewire\Catalog;

use App\Catalog\DeviceFields;
use App\Catalog\Library;
use App\Catalog\OwnDeviceModels;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\DeviceModel;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The company's own device models, the ones its asset form picks from: listed, added and edited. Needs assets.create,
 * as adding equipment does. Writes go through OwnDeviceModels. Importing them happens on Incoming updates, which this
 * page links to for anyone with imports.run, inside one client.
 */
#[Layout('layouts::tenant')]
#[Title('Device models')]
class DeviceModelIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    public function table(Table $table): Table
    {
        $tenant = app(Tenancy::class)->tenant();
        $own = app(OwnDeviceModels::class);

        return $table
            ->query(OwnDeviceModels::of($tenant))
            ->defaultSort('make')
            ->description(fn () => app(Tenancy::class)->viewingAllOrganizations() && auth()->user()->can('imports.run') ? 'Pick a client in the switcher to import device models.' : null)
            ->searchPlaceholder('Search makes and models')
            ->columns([
                TextColumn::make('make')->searchable()->sortable(),
                TextColumn::make('model')->searchable()->sortable(),
                TextColumn::make('part_number')->label('Part number')->placeholder('None')->toggleable(),
                TextColumn::make('type_key')->label('Type')->formatStateUsing(fn (?string $state) => DeviceFields::types()[$state] ?? $state)->placeholder('Not set'),
                TextColumn::make('u_height')->label('Height')->formatStateUsing(fn ($state) => $state > 0 ? rtrim(rtrim((string) $state, '0'), '.').'U' : null)->placeholder('Not racked'),
                TextColumn::make('ports')->label('Ports')->state(fn (DeviceModel $d) => $d->portSummary())->placeholder('None')->wrap(),
                TextColumn::make('typical_draw_w')->label('Typical draw')->suffix(' W')->placeholder('Not recorded')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type_key')->label('Type')->options(fn () => DeviceFields::types()),
            ])
            ->headerActions([
                Action::make('import')->label('Import CSV')->color('gray')
                    ->visible(fn () => auth()->user()->can('imports.run') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->url(fn () => route('incoming.index', ['records' => 'device_models'])),
                Action::make('addMake')->label('Add a make')->color('gray')->modalWidth('md')
                    ->visible(fn () => app(Library::class)->ownMakes())
                    ->modalDescription('A maker the Make list does not have yet, as the maker writes its name. Only your company sees it.')
                    ->schema([TextInput::make('name')->label('Make')->required()->maxLength(80)])
                    ->action(function (array $data) use ($own) {
                        try {
                            $make = $own->addMake(auth()->user(), $data['name']);
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(['mountedActions.0.data.name' => collect($e->errors())->flatten()->first()]);
                        }
                        Notification::make()->title($make->name.' added')->success()->send();
                    }),
                Action::make('add')->label('Add a device model')->modalWidth('5xl')
                    ->modalDescription('Enter it as the maker lists it. Typing its model on the equipment form then offers its details.')
                    ->schema(DeviceFields::schema(company: true, adding: true))
                    ->action(function (array $data) use ($own) {
                        try {
                            $entry = $own->add(auth()->user(), DeviceFields::attributes($data));
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(['mountedActions.0.data.model' => collect($e->errors())->flatten()->first()]);
                        }
                        Notification::make()->title($entry->label().' added')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->color('gray')->modalWidth('5xl')
                    ->visible(fn (DeviceModel $d) => OwnDeviceModels::editable($d, $tenant))
                    ->fillForm(fn (DeviceModel $d) => [...$d->only(['make', 'model', 'part_number', 'type_key', 'u_height', 'poe_budget_w', 'max_draw_w', 'typical_draw_w', 'datasheet_url', 'port_runs']),
                        'aliases' => $d->aliases ?? [], 'specs' => $d->specs ?? [], 'depth' => $d->full_depth === null ? null : ($d->full_depth ? 'full' : 'half')])
                    ->schema(DeviceFields::schema(company: true))
                    ->action(function (DeviceModel $d, array $data) use ($own) {
                        try {
                            $own->update(auth()->user(), $d, DeviceFields::attributes($data));
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(['mountedActions.0.data.model' => collect($e->errors())->flatten()->first()]);
                        }
                        Notification::make()->title('Saved')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No device models of your own yet')
            ->emptyStateDescription('Add the device models you buy, or import them from a CSV, and the equipment form offers their details.');
    }

    public function render(): View
    {
        return view('livewire.catalog.device-models');
    }
}
