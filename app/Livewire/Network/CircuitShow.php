<?php

namespace App\Livewire\Network;

use App\Features\Feature;
use App\Filament\Action;
use App\Files\RecordFiles;
use App\Livewire\Network\Concerns\OffersToDisconnectReplaced;
use App\Models\Circuit;
use App\Models\File;
use App\Models\PublishedService;
use App\Models\VendorContact;
use App\Network\Circuits;
use App\Network\NetworkForms;
use App\Network\PublishedServices;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One circuit: who provides it or that the company owns it, both ends, who to call (its own support number and the provider's Support and Billing
 * contacts), its IP block with the gateway and the equipment on each address, what it publishes (NAT and direct rows,
 * VPN peers), the circuit it reaches the internet through or the ones that reach it through this one, the circuit it
 * replaces or that replaces it, its files, and the changes that touched it.
 */
#[Layout('layouts::tenant')]
class CircuitShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use OffersToDisconnectReplaced;

    public Circuit $circuit;

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('3xl')
            ->visible(fn () => auth()->user()->can('network.manage'))
            ->schema(fn () => NetworkForms::circuit($this->circuit))
            ->fillForm(fn () => [...$this->circuit->only(['vendor_id', 'owned', 'kind', 'internet_service', 'status', 'circuit_id', 'secondary_circuit_id', 'speed', 'line_number', 'imei', 'sim_iccid',
                'private_network_id', 'subnet_id', 'support_phone', 'upstream_circuit_id', 'replaces_circuit_id', 'account_number',
                'billing_account_number', 'internal_account_number', 'monthly_cost', 'notes']),
                ...$this->circuit->endFields(), 'installed_on' => $this->circuit->installed_on?->toDateString(),
                'planned_install_on' => $this->circuit->planned_install_on?->toDateString(), 'disconnected_on' => $this->circuit->disconnected_on?->toDateString()])
            ->action(function (array $data) {
                // A far end the form leaves out is kept, or cleared when the form shows it as the location or a private
                // network takes its place.
                $far = filled($data['private_network_id'] ?? null) ? ['z_location_id' => null, 'z_asset_id' => null] : Arr::only($this->circuit->endFields(), ['z_location_id', 'z_asset_id']);
                $data = [...$far, ...$data];
                $wasActive = $this->circuit->status === 'active';
                app(Circuits::class)->save(auth()->user(), $this->circuit, $data);
                Notification::make()->title('Saved')->success()->send();
                $wasActive || $this->offerToDisconnectReplaced($this->circuit);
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

    private function canSeeFiles(): bool
    {
        return app(Tenancy::class)->tenant()->hasFeature(Feature::Files) && auth()->user()->can('files.view');
    }

    private function canManageFiles(): bool
    {
        return $this->canSeeFiles() && auth()->user()->can('files.manage');
    }

    public function attachFileAction(): Action
    {
        return Action::make('attachFile')->label('Attach from Files')->color('gray')->size('sm')
            ->visible(fn () => $this->canManageFiles())
            ->modalHeading('Attach a file')->modalDescription('It stays in Files, where it can be on other records too.')->modalSubmitActionLabel('Attach')
            ->schema([
                Select::make('file')->label('File')->required()->searchable()
                    ->options(fn () => File::active()->where('organization_id', $this->circuit->organization_id)
                        ->whereNotIn('id', app(RecordFiles::class)->for($this->circuit)->modelKeys())->orderBy('name')->pluck('name', 'public_id')->all()),
            ])
            ->action(function (array $data, RecordFiles $files) {
                $files->attach(auth()->user(), $this->circuit, $this->file($data));
                Notification::make()->title('File attached')->success()->send();
            });
    }

    /** Takes a file off this circuit. The file stays in Files. */
    public function removeFileAction(): Action
    {
        return Action::make('removeFile')->label('Remove from circuit')->iconButton()->icon('heroicon-m-x-mark')->color('gray')->size('sm')->tooltip('Remove from circuit')
            ->visible(fn () => $this->canManageFiles())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Take '.$this->file($arguments)->name.' off this circuit?')
            ->modalDescription('It stays in Files.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (array $arguments, RecordFiles $files) {
                $files->detach(auth()->user(), $this->circuit, $this->file($arguments));
                Notification::make()->title('File removed from the circuit')->body('It is still in Files.')->success()->send();
                $this->dispatch('circuit-file-removed');
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function file(array $arguments): File
    {
        return File::where('public_id', (string) ($arguments['file'] ?? ''))->firstOrFail();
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
        $this->circuit->load(['vendor.contacts', 'aLocation', 'aAsset.location', 'zLocation', 'zAsset.location', 'privateNetwork', 'subnet.addresses.asset', 'subnet.addresses.virtualMachine',
            'upstream.vendor', 'upstream.aLocation', 'upstream.aAsset.location', 'downstream.vendor', 'downstream.aLocation', 'downstream.aAsset.location', 'publishedServices.asset',
            'replaces.vendor', 'replacedBy.vendor']);

        return view('livewire.network.circuit-show', [
            'providerContacts' => $this->circuit->vendor?->contacts->whereIn('type', ['support', 'billing'])
                ->sortBy(fn (VendorContact $c) => [$c->type === 'support' ? 0 : 1, $c->sort])->values() ?? collect(),
            'files' => $this->canSeeFiles() ? app(RecordFiles::class)->for($this->circuit) : null,
            'canManageFiles' => $this->canManageFiles(),
        ])->title($this->circuit->label());
    }
}
