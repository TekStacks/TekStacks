<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Models\Circuit;
use App\Models\PublishedService;
use App\Models\VendorContact;
use App\Network\Circuits;
use App\Network\NetworkForms;
use App\Network\PublishedServices;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One circuit: who provides it, both ends, who to call (its own support number and the provider's Support and Billing
 * contacts), its IP block with the gateway and the equipment on each address, what it publishes (NAT and direct rows,
 * VPN peers), the circuit it reaches the internet through or the ones that reach it through this one, and the changes
 * that touched it.
 */
#[Layout('layouts::tenant')]
class CircuitShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Circuit $circuit;

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('3xl')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(fn () => NetworkForms::circuit($this->circuit))
            ->fillForm(fn () => [...$this->circuit->only(['vendor_id', 'kind', 'status', 'circuit_id', 'secondary_circuit_id', 'speed', 'line_number', 'imei', 'sim_iccid',
                'a_location_id', 'a_asset_id', 'z_location_id', 'z_asset_id', 'subnet_id', 'support_phone', 'upstream_circuit_id', 'account_number',
                'billing_account_number', 'internal_account_number', 'monthly_cost', 'notes']),
                'installed_on' => $this->circuit->installed_on?->toDateString()])
            ->action(function (array $data) {
                app(Circuits::class)->save(auth()->user(), $this->circuit, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function addServiceAction(): Action
    {
        return Action::make('addService')->label('Add service')->color('gray')->size('sm')->modalWidth('2xl')
            ->modalHeading('Add a published service')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(fn () => NetworkForms::publishedService($this->circuit))
            ->action(function (array $data) {
                app(PublishedServices::class)->add(auth()->user(), $this->circuit, $data);
                Notification::make()->title('Service added')->success()->send();
            });
    }

    public function editServiceAction(): Action
    {
        return Action::make('editService')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->size('sm')->tooltip('Edit')
            ->modalWidth('2xl')->modalHeading('Edit the published service')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(fn () => NetworkForms::publishedService($this->circuit))
            ->fillForm(fn (array $arguments) => $this->service($arguments)->only(['name', 'kind', 'external_address', 'internal_address', 'ports', 'asset_id', 'notes']))
            ->action(function (array $data, array $arguments) {
                app(PublishedServices::class)->save(auth()->user(), $this->service($arguments), $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteServiceAction(): Action
    {
        return Action::make('deleteService')->label('Remove')->iconButton()->icon('heroicon-o-trash')->color('danger')->size('sm')->tooltip('Remove')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Remove '.$this->service($arguments)->name.'?')
            ->modalDescription('The activity log keeps its history.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (array $arguments) {
                app(PublishedServices::class)->delete(auth()->user(), $this->service($arguments));
                Notification::make()->title('Service removed')->success()->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function service(array $arguments): PublishedService
    {
        return $this->circuit->publishedServices()->where('public_id', (string) ($arguments['service'] ?? ''))->firstOrFail();
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete '.$this->circuit->label().'?')
            ->modalDescription('For a circuit that was never real. One that was canceled is better kept as disconnected. The activity log keeps its history.')
            ->modalSubmitActionLabel('Delete')
            ->action(function () {
                app(Circuits::class)->delete(auth()->user(), $this->circuit);
                Notification::make()->title('Circuit deleted')->success()->send();
                $this->redirectRoute('network.circuits');
            });
    }

    public function render(): View
    {
        $this->circuit->load(['vendor.contacts', 'aLocation', 'aAsset', 'zLocation', 'zAsset', 'subnet.addresses.asset', 'subnet.addresses.virtualMachine',
            'upstream.vendor', 'upstream.aLocation', 'downstream.vendor', 'downstream.aLocation', 'publishedServices.asset']);

        return view('livewire.network.circuit-show', [
            'providerContacts' => $this->circuit->vendor?->contacts->whereIn('type', ['support', 'billing'])
                ->sortBy(fn (VendorContact $c) => [$c->type === 'support' ? 0 : 1, $c->sort])->values() ?? collect(),
        ])->title($this->circuit->label());
    }
}
