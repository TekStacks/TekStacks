<?php

namespace App\Livewire\Assets;

use App\Assets\AssetStatus;
use App\Assets\WarrantyContracts;
use App\Features\Feature;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Labels\PrintLabels;
use App\Labels\StatusTag;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Status;
use App\Models\WarrantyContract;
use App\Support\PublicIds;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::tenant')]
#[Title('Equipment')]
class AssetIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Filters ride in the address (?filters[status_id][value]=...), so the home page cards and other pages can link to a filtered list. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        $tenant = app(Tenancy::class)->tenant();
        $shown = fn (string $field) => $tenant->showsAssetField($field);

        return $table
            ->query(Asset::query()->with(['type', 'manufacturer', 'currentCustody.employee.department', 'organization', 'location', 'department', 'statusLabel']))
            ->recordUrl(fn (Asset $asset) => route('assets.show', $asset))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('organization.name')->label('Client')->sortable()
                    ->visible(fn () => app(Tenancy::class)->viewingAllOrganizations()),
                TextColumn::make('asset_tag')->visible($shown('asset_tag'))->label('Tag')->searchable()->sortable()->placeholder('Untagged'),
                TextColumn::make('type.name')->label('Type')->sortable(),
                TextColumn::make('manufacturer.name')->visible($shown('manufacturer_id'))->label('Make')->sortable(),
                TextColumn::make('model')->visible($shown('model'))->searchable()->sortable(),
                TextColumn::make('serial_number')->visible($shown('serial_number'))->label('Serial')->searchable()->copyable(),
                TextColumn::make('statusLabel.name')->label('Status')->visible($shown('status'))->badge()
                    ->color(fn (Asset $asset) => Color::hex($asset->statusLabel?->color ?? '#6b7280')),
                TextColumn::make('currentCustody.employee_snapshot.name')->label('Assigned to')->placeholder('Nobody')
                    ->description(fn (Asset $asset) => $asset->currentCustody?->loanDescription() ?? ($asset->is_loaner && ! $asset->currentCustody?->employee_id ? 'Loaner' : null)),
                TextColumn::make('department')->label('Department')->visible($shown('department_id'))->toggleable()
                    ->state(fn (Asset $asset) => $asset->departmentName())->placeholder('None'),
                TextColumn::make('location.name')->visible($shown('location_id'))->label('Location')->toggleable(),
                TextColumn::make('warranty_expires_at')->visible($shown('warranty_expires_at'))->label('Warranty')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
                ...AssetField::active()->for('equipment')->orderBy('sort')->orderBy('label')->get()->map(fn (AssetField $field) => TextColumn::make("custom.{$field->key}")
                    ->label($field->label)
                    ->formatStateUsing(fn ($state) => $field->display($state))
                    ->toggleable(isToggledHiddenByDefault: true))->all(),
            ])
            ->filters([
                SelectFilter::make('asset_type_id')->label('Type')->options(fn () => AssetType::orderBy('name')->pluck('name', 'public_id'))->publicIds(AssetType::class, 'asset_type_id'),
                SelectFilter::make('manufacturer_id')->visible($shown('manufacturer_id'))->label('Make')->options(fn () => Manufacturer::orderBy('name')->pluck('name', 'public_id'))->publicIds(Manufacturer::class, 'manufacturer_id'),
                SelectFilter::make('warranty_contract_id')->label('Warranty contract')->visible($shown('warranty_contract_id'))
                    ->options(fn () => WarrantyContract::orderBy('name')->pluck('name', 'public_id'))->publicIds(WarrantyContract::class, 'warranty_contract_id'),
                SelectFilter::make('rack_role')->label('Rack role')->options(Asset::RACK_ROLES)
                    ->visible(fn () => app(Tenancy::class)->tenant()->hasFeature(Feature::Network)),
                SelectFilter::make('location_id')->visible($shown('location_id'))->label('Location')->options(fn () => Location::orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class, 'location_id'),
                SelectFilter::make('department')->label('Department')->visible($shown('department_id'))
                    ->options(fn () => Department::active()->orderBy('name')->pluck('name', 'public_id'))
                    ->query(fn (Builder $query, array $data) => $query->when(PublicIds::key(Department::class, $data['value'] ?? null), fn (Builder $query, $id) => $query->inDepartment($id))),
                // Who holds it now: the people holding something, plus Nobody.
                SelectFilter::make('holder')->label('Assigned to')->searchable()
                    ->options(fn () => ['nobody' => 'Nobody'] + Employee::whereIn('id', AssetCustody::whereNull('ended_at')->whereNotNull('employee_id')->select('employee_id'))
                        ->orderBy('name')->pluck('name', 'public_id')->all())
                    ->query(fn (Builder $query, array $data) => match (true) {
                        ($data['value'] ?? null) === 'nobody' => $query->whereDoesntHave('custody', fn (Builder $q) => $q->whereNull('ended_at')->whereNotNull('employee_id')),
                        ($id = PublicIds::key(Employee::class, $data['value'] ?? null)) !== null => $query->whereHas('custody', fn (Builder $q) => $q->whereNull('ended_at')->where('employee_id', $id)),
                        default => $query,
                    }),
                TernaryFilter::make('is_loaner')->label('Loaners'),
                Filter::make('overdue')->label('Overdue loaners')->toggle()->query(fn (Builder $query) => $query->overdueLoans()),
                Filter::make('unprinted')->label('Label not printed')->toggle()->query(fn (Builder $query) => $query->whereNotNull('asset_tag')->where('asset_tag', '!=', '')->whereNull('label_printed_at')),
                SelectFilter::make('status_id')->label('Status')->visible($shown('status'))->options(fn () => Status::orderBy('sort')->orderBy('name')->pluck('name', 'public_id'))->publicIds(Status::class, 'status_id'),
                TernaryFilter::make('disposed')->label('Disposed equipment')
                    ->placeholder('Hide disposed')->trueLabel('Only disposed')->falseLabel('Hide disposed')
                    ->queries(
                        true: fn (Builder $query) => $query->where('status', AssetStatus::Disposed->value),
                        false: fn (Builder $query) => $query->active(),
                        blank: fn (Builder $query) => $query->active(),
                    ),
            ])
            ->headerActions([
                PrintLabels::unprintedAction(),
                Action::make('create')->label('Add equipment')
                    ->url(route('assets.create'))
                    ->visible(fn () => auth()->user()->can('create', Asset::class) && ! app(Tenancy::class)->viewingAllOrganizations()),
            ])
            ->recordActions(RowActions::icons([
                AssetActions::assign(),
                AssetActions::checkIn(),
                AssetActions::dispose(),
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->url(fn (Asset $asset) => route('assets.edit', $asset))
                    ->visible(fn (Asset $asset) => auth()->user()->can('update', $asset)),
            ]))
            ->description(fn () => app(Tenancy::class)->viewingAllOrganizations() ? 'Every client. Pick one in the switcher to add equipment.' : null)
            ->toolbarActions([
                PrintLabels::bulkAction(),
                StatusTag::bulkAction(),
                BulkAction::make('attachContract')->label('Attach to warranty contract')->icon('heroicon-o-shield-check')
                    ->visible(fn () => auth()->user()->can('assets.update') && $shown('warranty_contract_id'))
                    ->schema([
                        Select::make('warranty_contract_id')->label('Warranty contract')->required()->searchable()
                            ->options(fn () => WarrantyContract::orderByDesc('purchased_at')->pluck('name', 'public_id'))->publicIds(WarrantyContract::class),
                    ])
                    ->action(function (Collection $assets, array $data) {
                        $attached = app(WarrantyContracts::class)->attach(auth()->user(), WarrantyContract::findOrFail($data['warranty_contract_id']), $assets);

                        Notification::make()->title("Attached {$attached} to the contract")->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('No equipment yet')
            ->emptyStateDescription('Add the first laptop, desktop or anything else you track.');
    }

    public function render(): View
    {
        return view('livewire.assets.index');
    }
}
