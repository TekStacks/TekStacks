<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\VirtualMachine;
use App\Tenancy\OrganizationScope;
use App\Virtualization\Clusters;
use App\Virtualization\Forms;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One cluster: its hosts with their own cores and memory, its virtual machines
 * with their status, operating system and addresses, and the machines' vCPUs and memory totaled against the hosts'.
 */
#[Layout('layouts::tenant')]
class ClusterShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Cluster $cluster;

    private function canManage(): bool
    {
        return auth()->user()->can('network.manage');
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('2xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => Forms::cluster($this->cluster))
            ->fillForm(fn () => Forms::clusterFill($this->cluster))
            ->action(function (array $data) {
                app(Clusters::class)->save(auth()->user(), $this->cluster, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function archiveAction(): Action
    {
        return Action::make('archive')->label(fn () => $this->cluster->isArchived() ? 'Unarchive' : 'Archive')->color('gray')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn () => ($this->cluster->isArchived() ? 'Unarchive ' : 'Archive ').$this->cluster->name.'?')
            ->modalDescription(fn () => $this->cluster->isArchived() ? 'It is offered again for hosts and virtual machines.'
                : 'It is no longer offered for new hosts and virtual machines. What already names it keeps it; nothing is deleted.')
            ->modalSubmitActionLabel(fn () => $this->cluster->isArchived() ? 'Unarchive' : 'Archive')
            ->action(function () {
                app(Clusters::class)->archive(auth()->user(), $this->cluster, ! $this->cluster->isArchived());
                Notification::make()->title($this->cluster->isArchived() ? 'Archived' : 'Unarchived')->success()->send();
            });
    }

    public function addHostAction(): Action
    {
        return Action::make('addHost')->label('Add host')->color('gray')
            ->visible(fn () => $this->canManage() && ! $this->cluster->isArchived())
            ->modalDescription('Servers and storage of this client with a hypervisor set, not in another cluster. Set the hypervisor on the equipment first.')
            ->schema([
                Select::make('host')->label('Host')->required()->searchable()
                    ->options(fn () => Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->cluster->organization_id)
                        ->hosts()->active()->whereNull('cluster_id')->orderBy('asset_tag')->limit(500)->get()
                        ->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName()])),
            ])
            ->action(function (array $data) {
                $host = Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->cluster->organization_id)->where('public_id', $data['host'])->firstOrFail();
                app(Clusters::class)->addHost(auth()->user(), $this->cluster, $host);
                Notification::make()->title($host->networkName().' added')->success()->send();
            });
    }

    public function removeHostAction(): Action
    {
        return Action::make('removeHost')->label('Take out of the cluster')->iconButton()->icon('heroicon-o-x-mark')->tooltip('Take out of the cluster')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Take '.($this->host($arguments)?->networkName() ?? 'this host').' out of '.$this->cluster->name.'?')
            ->modalDescription('The equipment stays as it is. Refused while this cluster\'s virtual machines run on it.')
            ->modalSubmitActionLabel('Take out')
            ->action(function (array $arguments) {
                try {
                    app(Clusters::class)->removeHost(auth()->user(), $this->host($arguments) ?? abort(404));
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->first())->warning()->send();

                    return;
                }
                Notification::make()->title('Taken out of the cluster')->success()->send();
            });
    }

    private function host(array $arguments): ?Asset
    {
        return $this->cluster->hosts()->where('public_id', (string) ($arguments['host'] ?? ''))->first();
    }

    public function render(): View
    {
        $this->cluster->load('location');
        $hosts = $this->cluster->hosts()->with(['type', 'manufacturer'])->withCount(['virtualMachines' => fn ($q) => $q->active()])->orderBy('asset_tag')->get();
        $machines = $this->cluster->virtualMachines()->with(['host', 'addresses'])->orderByRaw("status = 'decommissioned'")->orderBy('name')->get();
        $active = $machines->reject(fn (VirtualMachine $vm) => $vm->isDecommissioned());
        $hostMemory = $hosts->map(fn (Asset $a) => Cluster::ramGigabytes($a->specs['ram'] ?? null))->filter();
        $hostCores = $hosts->map(fn (Asset $a) => (int) ($a->specs['cpu_cores'] ?? 0))->filter();

        return view('livewire.network.cluster-show', [
            'hosts' => $hosts,
            'machines' => $machines,
            'totals' => [
                'vcpus' => $active->sum('vcpus'),
                'memory' => (float) $active->sum(fn (VirtualMachine $vm) => (float) $vm->memory_gb),
                'cores' => $hostCores->sum(),
                'coresKnown' => $hostCores->count(),
                'hostMemory' => $hostMemory->sum(),
                'memoryKnown' => $hostMemory->count(),
            ],
        ])->title($this->cluster->name);
    }
}
