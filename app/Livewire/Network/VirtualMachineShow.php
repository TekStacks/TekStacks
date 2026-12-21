<?php

namespace App\Livewire\Network;

use App\Audit\Activity;
use App\Audit\Changes;
use App\Catalog\CustomValues;
use App\Features\Feature;
use App\Filament\Action;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\IpAddress;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Network\Subnets;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Virtualization\Forms;
use App\Virtualization\VirtualMachines;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One virtual machine or virtual appliance: its cluster and the host it runs on,
 * its details and addresses, the pages and changes about it, its Vault secrets and license seats, and its history,
 * where a move to another host shows as any change does.
 */
#[Layout('layouts::tenant')]
class VirtualMachineShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public VirtualMachine $virtualMachine;

    private function canManage(): bool
    {
        return auth()->user()->can('network.manage');
    }

    /** Recording an address is the network's own write: with the plan's Network documentation. */
    private function canRecordAddresses(): bool
    {
        return $this->canManage() && app(Tenancy::class)->tenant()->hasFeature(Feature::Network);
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('4xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => Forms::virtualMachine($this->virtualMachine))
            ->fillForm(fn () => Forms::virtualMachineFill($this->virtualMachine))
            ->action(function (array $data) {
                app(VirtualMachines::class)->save(auth()->user(), $this->virtualMachine, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function decommissionAction(): Action
    {
        return Action::make('decommission')->label('Decommission')->color('danger')->outlined()
            ->visible(fn () => $this->canManage() && ! $this->virtualMachine->isDecommissioned())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Decommission '.$this->virtualMachine->name.'?')
            ->modalDescription('It is kept, with its history, cluster and host, and left out of the lists. Edit it and set it active again to bring it back.')
            ->schema(fn () => $this->virtualMachine->addresses()->exists() && $this->canRecordAddresses() ? [
                Toggle::make('release')->label('Release its addresses, so they are free in their subnets')->default(false),
            ] : [])
            ->modalSubmitActionLabel('Decommission')
            ->action(function (array $data) {
                app(VirtualMachines::class)->decommission(auth()->user(), $this->virtualMachine, (bool) ($data['release'] ?? false));
                Notification::make()->title('Decommissioned')->success()->send();
            });
    }

    public function addAddressAction(): Action
    {
        return Action::make('addAddress')->label('Add address')->color('gray')->size('sm')->modalWidth('2xl')
            ->visible(fn () => $this->canRecordAddresses() && ! $this->virtualMachine->isDecommissioned())
            ->schema([
                Grid::make(2)->schema([
                    Select::make('subnet')->label('Subnet')->required()->searchable()
                        ->options(fn () => Subnet::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->virtualMachine->organization_id)
                            ->orderBy('version')->orderBy('range_start')->get()->mapWithKeys(fn (Subnet $s) => [$s->public_id => $s->label()])),
                    TextInput::make('address')->required()->maxLength(45)->placeholder('10.20.1.40'),
                    Select::make('kind')->options(IpAddress::KINDS)->default('static')->required()->selectablePlaceholder(false),
                    TextInput::make('note')->maxLength(255),
                ]),
            ])
            ->action(function (array $data) {
                $subnet = Subnet::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->virtualMachine->organization_id)->where('public_id', $data['subnet'])->firstOrFail();
                app(Subnets::class)->addAddress(auth()->user(), $subnet, ['address' => $data['address'], 'kind' => $data['kind'], 'note' => $data['note'] ?? null,
                    'virtual_machine_id' => $this->virtualMachine->getKey(), 'hostname' => $this->virtualMachine->hostname]);
                Notification::make()->title($data['address'].' recorded')->success()->send();
            });
    }

    public function releaseAddressAction(): Action
    {
        return Action::make('releaseAddress')->label('Release')->iconButton()->icon('heroicon-o-x-mark')->tooltip('Release')->color('gray')->size('sm')
            ->visible(fn () => $this->canRecordAddresses())
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Release '.($this->address($arguments)?->address ?? 'this address').'?')
            ->modalDescription('It becomes free in its subnet. The activity log keeps its history.')
            ->modalSubmitActionLabel('Release')
            ->action(fn (array $arguments) => app(Subnets::class)->deleteAddress(auth()->user(), $this->address($arguments) ?? abort(404)));
    }

    private function address(array $arguments): ?IpAddress
    {
        return $this->virtualMachine->addresses()->where('public_id', (string) ($arguments['address'] ?? ''))->first();
    }

    /**
     * Its history from the activity log: added, each edit old to new (a host move as host names), decommissioned.
     *
     * @return Collection<int, array{at: mixed, title: string, lines: list<string>, by: ?string}>
     */
    private function history(): Collection
    {
        $names = [
            'host_asset_id' => fn ($id) => Asset::withoutGlobalScope(OrganizationScope::class)->find($id)?->networkName(),
            'cluster_id' => fn ($id) => Cluster::withoutGlobalScope(OrganizationScope::class)->find($id)?->name,
            'vendor_id' => fn ($id) => Vendor::find($id)?->name,
        ];
        $labels = ['host_asset_id' => 'Host', 'cluster_id' => 'Cluster', 'vendor_id' => 'Vendor', 'vcpus' => 'vCPUs', 'memory_gb' => 'Memory (GB)', 'os' => 'Operating system',
            'os_version' => 'Version', 'decommissioned_at' => 'Decommissioned'];
        $fields = CustomValues::fields('virtual_machine')->keyBy('key');
        $show = fn (string $key, mixed $value) => match (true) {
            $value === null || $value === '' => 'empty',
            isset($names[$key]) => $names[$key]($value) ?? 'a removed record',
            $key === 'status' => VirtualMachine::STATUSES[$value] ?? $value,
            $key === 'kind' => VirtualMachine::KINDS[$value] ?? $value,
            default => Changes::show($key, $value),
        };

        return Activity::whereMorphedTo('subject', $this->virtualMachine)->with('causer')->latest('id')->limit(100)->get()
            ->map(function (Activity $entry) use ($labels, $show, $fields) {
                $new = (array) ($entry->properties['attributes'] ?? []);
                $old = (array) ($entry->properties['old'] ?? []);
                $lines = [];
                if ($entry->event === 'updated') {
                    foreach ($new as $key => $value) {
                        if ($key === 'custom') {
                            foreach ((array) $value + (array) ($old['custom'] ?? []) as $k => $_) {
                                [$was, $now] = [$old['custom'][$k] ?? null, $value[$k] ?? null];
                                if ($was !== $now && ($f = $fields->get($k))) {
                                    $lines[] = $f->label.': '.($f->display($was) ?? 'empty').' to '.($f->display($now) ?? 'empty');
                                }
                            }

                            continue;
                        }
                        if (in_array($key, ['organization_id', 'tenant_id'], true)) {
                            continue;
                        }
                        $lines[] = Changes::label($key, $labels).': '.$show($key, $old[$key] ?? null).' to '.$show($key, $value);
                    }
                }

                return [
                    'at' => $entry->created_at,
                    'title' => match ($entry->event) {
                        'created' => 'Added',
                        'updated' => ($new['status'] ?? null) === 'decommissioned' ? 'Decommissioned' : 'Changed',
                        default => ucfirst((string) $entry->event),
                    },
                    'lines' => $lines,
                    'by' => $entry->causer?->name,
                ];
            })
            ->reject(fn (array $row) => $row['title'] !== 'Added' && $row['lines'] === []);
    }

    public function render(): View
    {
        $this->virtualMachine->load(['cluster', 'host', 'vendor', 'addresses.subnet']);
        $tenant = app(Tenancy::class)->tenant();

        return view('livewire.network.virtual-machine-show', [
            'custom' => CustomValues::rows('virtual_machine', $this->virtualMachine->custom),
            'history' => $this->history(),
            'seats' => $tenant->hasFeature(Feature::Licenses) && auth()->user()->can('licenses.view'),
            'subnetLinks' => $tenant->hasFeature(Feature::Network),
        ])->title($this->virtualMachine->name);
    }
}
