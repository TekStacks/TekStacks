<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Maps\MapProvider;
use App\Network\CircuitMaps;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The circuit map: the client's circuits drawn between their locations, as a schematic
 * people can arrange or on a street map by address. The drawing is in the browser (resources/js/circuit-map.js), from
 * network.circuit-map.data. Needs network.view and the plan's Network; arranging needs network.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Circuit map')]
class CircuitMapPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Url]
    public string $view = 'schematic';

    public function mount(MapProvider $maps): void
    {
        // With no map provider there is no street map: the schematic alone.
        $this->view = $this->view === 'street' && $maps->enabled() ? 'street' : 'schematic';
    }

    /**
     * Keeps where locations and clouds were dragged to.
     *
     * @param  array<string, mixed>  $positions
     */
    public function place(array $positions): void
    {
        app(CircuitMaps::class)->place(auth()->user(), $positions);
    }

    public function resetAction(): Action
    {
        return Action::make('reset')->label('Reset layout')->color('gray')
            ->visible(fn () => $this->canPlace() && $this->view === 'schematic')
            ->requiresConfirmation()->modalHeading('Reset the layout?')
            ->modalDescription(fn () => 'Every location and cloud goes back to where the automatic layout puts it, for '.$this->everyone().'.')
            ->modalSubmitActionLabel('Reset')
            ->action(function () {
                app(CircuitMaps::class)->reset(auth()->user());
                $this->dispatch('circuit-map-reset');
                Notification::make()->title('Layout reset')->success()->send();
            });
    }

    /** Who shares the layout. */
    private function everyone(): string
    {
        return app(Tenancy::class)->tenant()->managesClients() ? 'everyone in this client' : 'everyone in your company';
    }

    public function canPlace(): bool
    {
        return auth()->user()->can('network.manage');
    }

    public function render(MapProvider $maps): View
    {
        return view('livewire.network.circuit-map', [
            'config' => [
                'data' => route('network.circuit-map.data'),
                'canPlace' => $this->canPlace(),
                'map' => $maps->enabled() ? $maps->browserConfig(request()) : null,
            ],
            'everyone' => $this->everyone(),
        ]);
    }
}
