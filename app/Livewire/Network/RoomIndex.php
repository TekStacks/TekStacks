<?php

namespace App\Livewire\Network;

use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Location;
use App\Models\Room;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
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

/** The current client's rooms. */
#[Layout('layouts::tenant')]
#[Title('Rooms')]
class RoomIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Room::query()->with('location')->withCount('racks'))
            ->defaultSort('name')
            ->recordUrl(fn (Room $room) => route('network.rooms.show', $room))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')->wrap(),
                TextColumn::make('location.name')->label('Location')->searchable()->wrap(),
                TextColumn::make('racks_count')->label('Racks'),
            ])
            ->filters([
                SelectFilter::make('location_id')->label('Location')->options(fn () => Location::orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class, 'location_id'),
            ])
            ->emptyStateHeading('No rooms yet')
            ->emptyStateDescription('Rooms are added on a location\'s page.');
    }

    public function render(): View
    {
        return view('livewire.network.rooms');
    }
}
