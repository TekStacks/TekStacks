<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\PowerCircuit;
use App\Models\Room;
use App\Network\Power;
use App\Network\PowerPath;
use App\Network\Racks;
use App\Network\Rooms;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** A room: its racks side by side and the circuits landing at its location. */
#[Layout('layouts::tenant')]
class RoomShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Room $room;

    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')->required()->maxLength(120)->placeholder('Server room, MDF, Closet 2'),
            TextInput::make('floor')->maxLength(40),
            Textarea::make('notes')->rows(2)->placeholder('Where the key is, the door code, what is on the wall'),
        ];
    }

    public function addRackAction(): Action
    {
        return Action::make('addRack')->label('Add rack')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(RackIndex::fields())
            ->fillForm(fn () => ['type' => 'four_post', 'height_u' => 42, 'numbering' => 'bottom', 'location_id' => $this->room->location_id, 'room_id' => $this->room->getKey()])
            ->action(function (array $data) {
                $rack = app(Racks::class)->add(auth()->user(), $data, room: $this->room);
                $this->redirectRoute('network.racks.show', $rack);
            });
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function circuitFields(): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Circuit 14')->columnSpan(3),
                TextInput::make('panel')->maxLength(60),
                TextInput::make('breaker')->maxLength(20),
                TextInput::make('receptacle')->maxLength(20)->placeholder('L5-30, 5-20'),
                TextInput::make('voltage')->suffix('V')->integer()->minValue(1)->maxValue(1000)->placeholder('120'),
                TextInput::make('amps')->suffix('A')->integer()->minValue(1)->maxValue(1000)->placeholder('20'),
                TextInput::make('note')->maxLength(255),
            ]),
        ];
    }

    public function addCircuitAction(): Action
    {
        return Action::make('addCircuit')->label('Add power circuit')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(self::circuitFields())
            ->action(function (array $data) {
                app(Power::class)->addCircuit(auth()->user(), $this->room, $data);
            });
    }

    public function editCircuitAction(): Action
    {
        return Action::make('editCircuit')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->tooltip('Edit')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(self::circuitFields())
            ->fillForm(fn (array $arguments) => $this->circuit($arguments)->only(['name', 'panel', 'breaker', 'receptacle', 'voltage', 'amps', 'note']))
            ->action(fn (array $data, array $arguments) => app(Power::class)->saveCircuit(auth()->user(), $this->circuit($arguments), $data));
    }

    public function deleteCircuitAction(): Action
    {
        return Action::make('deleteCircuit')->label('Delete')->iconButton()->icon('heroicon-o-trash')->tooltip('Delete')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->requiresConfirmation()->modalHeading('Delete this power circuit?')->modalDescription('Equipment fed from it loses that feed.')
            ->action(fn (array $arguments) => app(Power::class)->deleteCircuit(auth()->user(), $this->circuit($arguments)));
    }

    private function circuit(array $arguments): PowerCircuit
    {
        return PowerCircuit::where('room_id', $this->room->getKey())->where('public_id', (string) ($arguments['circuit'] ?? ''))->firstOrFail();
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(self::fields())
            ->fillForm(fn () => $this->room->only(['name', 'floor', 'notes']))
            ->action(fn (array $data) => app(Rooms::class)->save(auth()->user(), $this->room, $data));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->requiresConfirmation()->modalDescription('Its racks stay, at the same location, without a room.')
            ->action(function () {
                $location = $this->room->location;
                app(Rooms::class)->delete(auth()->user(), $this->room);
                Notification::make()->title('Room deleted')->success()->send();
                $this->redirectRoute('locations.show', $location);
            });
    }

    public function render(): View
    {
        $this->room->loadMissing(['location', 'racks']);

        return view('livewire.network.room-show', [
            'power' => PowerPath::forRoom($this->room),
            'equipment' => Asset::where('room_id', $this->room->getKey())->active()->with(['type', 'manufacturer'])->orderBy('asset_tag')->limit(200)->get(),
            'circuits' => Circuit::with('vendor')->where(fn ($q) => $q->where('a_location_id', $this->room->location_id)->orWhere('z_location_id', $this->room->location_id))->get(),
        ])->title($this->room->name);
    }
}
