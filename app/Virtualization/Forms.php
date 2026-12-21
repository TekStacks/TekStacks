<?php

namespace App\Virtualization;

use App\Catalog\CustomValues;
use App\Models\Asset;
use App\Models\Cluster;
use App\Models\Location;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Network\NetworkForms;
use App\Support\PublicIds;
use App\Tenancy\OrganizationScope;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The cluster and virtual machine forms. Choices come from the record's own client, by public id; a machine's host is
 * offered from its cluster's hosts, or every host for a standalone one.
 */
final class Forms
{
    /** @return list<Component> */
    public static function cluster(?Cluster $cluster = null): array
    {
        $organizationId = NetworkForms::organizationId($cluster?->organization_id);

        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Main cluster'),
                Select::make('platform')->options(Cluster::PLATFORMS)->required()->default('vsphere')->selectablePlaceholder(false),
                Select::make('location_id')->label('Location')->placeholder('Not recorded')
                    ->options(fn () => Location::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereNull('archived_at')->orderBy('name')->pluck('name', 'public_id'))
                    ->publicIds(Location::class),
                TextInput::make('management_url')->label('Management address')->url()->maxLength(255)->placeholder('https://vcenter.example.com')
                    ->helperText('vCenter, Prism, the Proxmox web UI or Windows Admin Center.'),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    /** @return array<string, mixed> What the cluster form edits, by public id. */
    public static function clusterFill(Cluster $cluster): array
    {
        return $cluster->only($cluster->getFillable());
    }

    /** @return list<Component> */
    public static function virtualMachine(?VirtualMachine $vm = null): array
    {
        $organizationId = NetworkForms::organizationId($vm?->organization_id);

        return [
            Grid::make(3)->schema([
                Select::make('kind')->options(VirtualMachine::KINDS)->required()->default('vm')->selectablePlaceholder(false)->live(),
                TextInput::make('name')->required()->maxLength(120)->placeholder('FS-02')->helperText('As the hypervisor lists it.'),
                Select::make('status')->options(array_diff_key(VirtualMachine::STATUSES, ['decommissioned' => true]))->required()->default('active')->selectablePlaceholder(false)
                    ->visible(! $vm?->isDecommissioned()),
                Select::make('cluster_id')->label('Cluster')->placeholder('None, a standalone host')->searchable()->live()
                    ->options(fn () => Cluster::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                        ->where(fn ($q) => $q->whereNull('archived_at')->when($vm?->cluster_id, fn ($q) => $q->orWhere('id', $vm->cluster_id)))
                        ->orderBy('name')->pluck('name', 'public_id'))
                    ->publicIds(Cluster::class)
                    ->afterStateUpdated(fn (Set $set) => $set('host_asset_id', null)),
                Select::make('host_asset_id')->label(fn (Get $get) => filled($get('cluster_id')) ? 'Runs on' : 'Host')->searchable()
                    ->placeholder(fn (Get $get) => filled($get('cluster_id')) ? 'Not recorded' : 'Pick its host')
                    ->required(fn (Get $get) => blank($get('cluster_id')))
                    ->options(fn (Get $get) => self::hosts($organizationId, PublicIds::key(Cluster::class, $get('cluster_id')), $vm?->host_asset_id))
                    ->publicIds(Asset::class)
                    ->helperText(fn (Get $get) => filled($get('cluster_id')) ? 'The host it runs on now. A move is kept in its history.' : 'Servers and storage with a hypervisor.'),
                TextInput::make('hostname')->maxLength(255)->placeholder('fs02.corp.example.com'),
                TextInput::make('os')->label(fn (Get $get) => $get('kind') === 'appliance' ? 'Product' : 'Operating system')->maxLength(120)
                    ->placeholder(fn (Get $get) => $get('kind') === 'appliance' ? 'FortiGate VM' : 'Windows Server'),
                TextInput::make('os_version')->label('Version')->maxLength(60)->placeholder(fn (Get $get) => $get('kind') === 'appliance' ? '7.4.3' : '2025'),
                Select::make('vendor_id')->label('Vendor')->placeholder('Not recorded')->searchable()
                    ->visible(fn (Get $get) => $get('kind') === 'appliance')
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class),
                TextInput::make('vcpus')->label('vCPUs')->integer()->minValue(1)->maxValue(4096),
                TextInput::make('memory_gb')->label('Memory')->numeric()->minValue(0.01)->suffix('GB'),
                TextInput::make('disks')->maxLength(255)->placeholder('C: 120 GB, D: 500 GB'),
            ]),
            CustomValues::section('virtual_machine'),
            Textarea::make('notes')->rows(2),
        ];
    }

    /** @return array<string, mixed> */
    public static function virtualMachineFill(VirtualMachine $vm): array
    {
        return [...$vm->only(array_diff($vm->getFillable(), ['custom'])), 'custom' => $vm->custom ?? []];
    }

    /**
     * The client's hosts, a cluster's own when one is picked, with the one it has kept even if it stopped being one.
     *
     * @return array<string, string>
     */
    public static function hosts(int $organizationId, ?int $clusterId, ?int $current = null): array
    {
        return Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
            ->where(fn ($q) => $q->where(fn ($hosts) => $hosts->hosts()->active()->when($clusterId, fn ($q) => $q->where('cluster_id', $clusterId)))
                ->when($current, fn ($q) => $q->orWhere('id', $current)))
            ->with('cluster')->orderBy('asset_tag')->orderBy('name')->limit(500)->get()
            ->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName().($clusterId === null && $a->cluster ? ' ('.$a->cluster->name.')' : '')])->all();
    }
}
