<?php

namespace App\Livewire\Assets;

use App\Assets\WarrantyContracts;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Vendor;
use App\Models\WarrantyContract;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Warranty contracts, one per purchase, each covering any number of items.
 * Viewing needs assets.view; adding and editing assets.update.
 */
#[Layout('layouts::tenant')]
#[Title('Warranty contracts')]
class WarrantyContractIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(150)->placeholder('2026 laptop refresh'),
                Select::make('vendor_id')->label('Vendor')->searchable()->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class),
                TextInput::make('order_number')->label('Order number')->maxLength(100),
                TextInput::make('contract_number')->label('Contract number')->maxLength(100),
                TextInput::make('coverage')->maxLength(255)->placeholder('ProSupport Plus, next business day')->columnSpanFull(),
                DatePicker::make('purchased_at')->label('Purchased'),
                TextInput::make('cost')->numeric()->minValue(0)->prefix('$'),
                DatePicker::make('starts_at')->label('Coverage starts'),
                DatePicker::make('ends_at')->label('Coverage ends')->afterOrEqual('starts_at'),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    public function table(Table $table): Table
    {
        $canEdit = fn () => auth()->user()->can('assets.update') && ! app(Tenancy::class)->viewingAllOrganizations();

        return $table
            ->query(WarrantyContract::query()->with('vendor')->withCount(['assets' => fn ($q) => $q->active()]))
            ->defaultSort('ends_at')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (WarrantyContract $c) => $c->coverage),
                TextColumn::make('vendor.name')->label('Vendor'),
                TextColumn::make('contract_number')->label('Contract')->searchable()->description(fn (WarrantyContract $c) => $c->order_number ? "Order {$c->order_number}" : null),
                TextColumn::make('assets_count')->label('Covers'),
                TextColumn::make('ends_at')->label('Ends')->date()->sortable()
                    ->badge()->color(fn (WarrantyContract $c) => match (true) {
                        $c->ends_at === null => 'gray',
                        $c->isExpired() => 'danger',
                        $c->ends_at->lte(now()->addMonths(3)) => 'warning',
                        default => 'success',
                    }),
            ])
            ->headerActions([
                Action::make('create')->label('Add warranty contract')->visible($canEdit)->schema(self::fields())->modalWidth('2xl')
                    ->action(function (array $data) {
                        app(WarrantyContracts::class)->save(auth()->user(), null, $data);
                        Notification::make()->title("{$data['name']} added")->body('Attach equipment from its form or from the equipment list.')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('equipment')->label('Covered equipment')->icon('heroicon-o-computer-desktop')
                    ->url(fn (WarrantyContract $c) => route('assets.index', ['filters' => ['warranty_contract_id' => ['value' => $c->public_id]]])),
                Action::make('edit')->icon('heroicon-o-pencil-square')->visible($canEdit)->modalWidth('2xl')
                    ->schema(self::fields())
                    ->fillForm(fn (WarrantyContract $c) => [...$c->only(['vendor_id', 'name', 'order_number', 'contract_number', 'coverage', 'cost', 'notes']),
                        'purchased_at' => $c->purchased_at?->toDateString(), 'starts_at' => $c->starts_at?->toDateString(), 'ends_at' => $c->ends_at?->toDateString()])
                    ->action(function (WarrantyContract $c, array $data) {
                        app(WarrantyContracts::class)->save(auth()->user(), $c, $data);
                        Notification::make()->title('Saved')->body('Covered equipment updated to match.')->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No warranty contracts yet')
            ->emptyStateDescription('Add one per purchase, then attach the equipment it covers.');
    }

    public function render(): View
    {
        return view('livewire.assets.warranty-contracts');
    }
}
