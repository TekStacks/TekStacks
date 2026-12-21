<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Location;
use App\Models\Rack;
use App\Models\Room;
use App\Network\Racks;
use App\Support\PublicIds;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The current client's racks. */
#[Layout('layouts::tenant')]
#[Title('Racks')]
class RackIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Rack A, Closet 2'),
                Select::make('type')->options(Rack::TYPES)->default('four_post')->required()->selectablePlaceholder(false),
                Select::make('location_id')->label('Location')->placeholder('Not recorded')->live()
                    ->options(fn () => Location::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class),
                Select::make('room_id')->label('Room')->placeholder('No room')
                    ->helperText('Optional. Rooms are added on a location\'s page.')
                    ->options(fn (Get $get) => Room::query()->when(PublicIds::key(Location::class, $get('location_id')), fn ($q, $id) => $q->where('location_id', $id))
                        ->orderBy('name')->pluck('name', 'public_id'))->publicIds(Room::class),
                TextInput::make('height_u')->label('Height')->suffix('U')->integer()->minValue(1)->maxValue(60)->default(42)->required(),
                TextInput::make('usable_u')->label('Usable')->suffix('U')->integer()->minValue(1)->maxValue(60)->placeholder('All of it')
                    ->helperText('Less when the top is taken by a fan tray or shelf.'),
                Select::make('numbering')->label('U 1 is at the')->options(['bottom' => 'Bottom', 'top' => 'Top'])->default('bottom')->required()->selectablePlaceholder(false),
                TextInput::make('depth_in')->label('Depth')->suffix('in')->integer()->minValue(1)->maxValue(60)->placeholder('Not recorded'),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Rack::query()->with(['location', 'room'])->withCount('assets'))
            ->defaultSort('name')
            ->recordUrl(fn (Rack $rack) => route('network.racks.show', $rack))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                TextColumn::make('location.name')->label('Location')->placeholder('Not recorded')->description(fn (Rack $rack) => $rack->room?->name),
                TextColumn::make('type')->formatStateUsing(fn (Rack $rack) => $rack->typeLabel()),
                TextColumn::make('height_u')->label('Height')->suffix('U'),
                TextColumn::make('used')->label('In use')->state(fn (Rack $rack) => $rack->usedUnits().' U, '.trans_choice(':count piece of equipment|:count pieces of equipment', $rack->assets_count)),
            ])
            ->filters([
                SelectFilter::make('location_id')->label('Location')->options(fn () => Location::orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class, 'location_id'),
            ])
            ->headerActions([
                Action::make('create')->label('Add rack')
                    ->visible(fn () => auth()->user()->can('network.manage') && ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(self::fields())
                    ->action(function (array $data) {
                        $rack = app(Racks::class)->add(auth()->user(), $data);
                        $this->redirectRoute('network.racks.show', $rack);
                    }),
            ])
            ->emptyStateHeading('No racks yet')
            ->emptyStateDescription('Add a rack, then place equipment in it from each piece of equipment\'s Network section.');
    }

    public function render(): View
    {
        return view('livewire.network.racks');
    }
}
