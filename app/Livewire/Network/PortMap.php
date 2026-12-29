<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Models\Asset;
use App\Models\AssetMacAddress;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\Lag;
use App\Models\Port;
use App\Models\Vlan;
use App\Network\CableTrace;
use App\Network\NetworkForms;
use App\Network\Placement;
use App\Network\PortPanel;
use App\Network\Ports;
use App\Tenancy\OrganizationScope;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A device's port map, drawn like UniFi and Omada draw a switch: hover a port for
 * what it reaches, click it to describe it and connect it in place. The far end follows. Works for
 * switches, firewalls and routers, and for a server's or an array's NICs. Shown with network.view,
 * changed with network.manage.
 */
#[Layout('layouts::tenant')]
class PortMap extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Asset $asset;

    private function canManage(): bool
    {
        return auth()->user()->can('network.manage');
    }

    /** Other equipment at this client, for the far end. @return array<string, string> */
    private function equipment(): array
    {
        return Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->whereKeyNot($this->asset->getKey())
            ->active()->with('manufacturer')->orderBy('asset_tag')->limit(1000)->get()
            ->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName().($a->port_count ? " ({$a->port_count} ports)" : '')])->all();
    }

    private function farAsset(?string $publicId): ?Asset
    {
        return $publicId ? Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->where('public_id', $publicId)->first() : null;
    }

    public function setUpAction(): Action
    {
        return Action::make('setUp')->label(fn () => $this->asset->port_count ? 'Ports and types' : 'Set up ports')->color('gray')
            ->visible(fn () => $this->canManage())->modalWidth('3xl')
            ->modalDescription('Each line is a run of ports in order, for example 24 RJ45 at 1G with PoE+, then 2 SFP, then 2 SFP+. Any single port can still be changed by clicking it.')
            ->schema([
                Repeater::make('groups')->hiddenLabel()->addActionLabel('Add ports')->minItems(1)->maxItems(32)->reorderable()->defaultItems(1)
                    ->table([
                        TableColumn::make('How many'),
                        TableColumn::make('Type'),
                        TableColumn::make('Speed'),
                        TableColumn::make('PoE'),
                    ])
                    ->schema([
                        TextInput::make('count')->integer()->minValue(1)->maxValue(512)->default(24)->required(),
                        Select::make('kind')->options(Port::KINDS)->default('rj45')->selectablePlaceholder(false),
                        Select::make('speed')->options(self::speedOptions())->placeholder('Usual'),
                        Select::make('poe')->options(Port::POE)->placeholder('None'),
                    ]),
            ])
            ->fillForm(fn () => ['groups' => $this->groups()])
            ->action(function (array $data) {
                try {
                    app(Ports::class)->layout(auth()->user(), $this->asset, $data['groups'] ?? []);
                } catch (\InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title('Ports set up')->success()->send();
            });
    }

    /**
     * The ports as they are now, as runs of the same type, speed and PoE, so the form shows exactly what
     * is drawn and saving it unchanged changes nothing.
     *
     * @return list<array{count: int, kind: string, speed: ?string, poe: ?string}>
     */
    private function groups(): array
    {
        $count = (int) $this->asset->port_count;
        if ($count < 1) {
            return [['count' => 24, 'kind' => 'rj45', 'speed' => null, 'poe' => null]];
        }
        $ports = $this->asset->ports()->get()->keyBy('number');
        $groups = [];
        for ($n = 1; $n <= $count; $n++) {
            $port = $ports->get($n);
            $line = ['kind' => $port?->kind ?? 'rj45', 'speed' => $port?->speed, 'poe' => $port?->poe];
            $last = array_key_last($groups);
            if ($last !== null && array_diff_key($groups[$last], ['count' => 0]) == $line) {
                $groups[$last]['count']++;
            } else {
                $groups[] = ['count' => 1, ...$line];
            }
        }

        return $groups;
    }

    /** @return array<string, string> */
    private static function speedOptions(): array
    {
        return collect(Port::SPEEDS)->mapWithKeys(fn ($s) => [$s => $s === '100M' ? '100 Mb' : $s.'bE'])->all();
    }

    /** This client's VLANs, for a port. @return array<string, string> */
    private function vlanOptions(): array
    {
        return Vlan::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)
            ->with('locations')->orderBy('number')->get()
            ->mapWithKeys(fn (Vlan $v) => [$v->public_id => $v->label().($v->locations->isNotEmpty() ? ' ('.Placement::names($v->locations).')' : '')])->all();
    }

    /** @return array<string, string> */
    private function lagOptions(): array
    {
        return $this->asset->lags()->pluck('name', 'public_id')->all();
    }

    /** @return list<\Filament\Schemas\Components\Component|Field> */
    private function lagFields(bool $withPorts = true): array
    {
        return array_values(array_filter([
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(40)->placeholder('Po1, LAG 1, bond0'),
                Select::make('protocol')->options(Lag::PROTOCOLS)->default('lacp')->selectablePlaceholder(false),
            ]),
            $withPorts ? Select::make('ports')->label('Member ports')->multiple()
                ->options(fn () => collect(range(1, max(1, (int) $this->asset->port_count)))->mapWithKeys(fn ($n) => [(string) $n => 'Port '.$n])->all()) : null,
            TextInput::make('note')->maxLength(255),
        ]));
    }

    private function findLag(array $arguments): Lag
    {
        return $this->asset->lags()->where('public_id', $arguments['lag'] ?? '')->firstOrFail();
    }

    public function addLagAction(): Action
    {
        return Action::make('addLag')->label('Add link aggregation')->color('gray')->size('sm')->modalWidth('xl')
            ->visible(fn () => $this->canManage() && $this->asset->port_count)
            ->schema(fn () => $this->lagFields())
            ->action(function (array $data) {
                app(Ports::class)->addLag(auth()->user(), $this->asset, $data);
                Notification::make()->title($data['name'].' added')->success()->send();
            });
    }

    public function editLagAction(): Action
    {
        return Action::make('editLag')->label('Edit')->link()->size('sm')->modalWidth('xl')
            ->visible(fn () => $this->canManage())
            ->modalHeading(fn (array $arguments) => 'Edit '.$this->findLag($arguments)->name)
            ->schema(fn () => $this->lagFields())
            ->fillForm(fn (array $arguments) => [...$this->findLag($arguments)->only(['name', 'protocol', 'note']), 'ports' => $this->findLag($arguments)->ports()->pluck('number')->map(fn ($n) => (string) $n)->all()])
            ->action(fn (array $data, array $arguments) => app(Ports::class)->saveLag(auth()->user(), $this->findLag($arguments), $data));
    }

    public function deleteLagAction(): Action
    {
        return Action::make('deleteLag')->label('Remove')->link()->color('danger')->size('sm')
            ->visible(fn () => $this->canManage())->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Remove '.$this->findLag($arguments)->name.'?')
            ->modalDescription('Its ports stay, outside any group.')
            ->action(fn (array $arguments) => app(Ports::class)->deleteLag(auth()->user(), $this->findLag($arguments)));
    }

    public function editPortAction(): Action
    {
        return Action::make('editPort')->visible(fn () => $this->canManage())->modalWidth('2xl')
            ->modalHeading(fn (array $arguments) => $this->asset->networkName().', port '.(int) ($arguments['number'] ?? 0))
            ->modalSubmitActionLabel('Save')
            ->schema(fn (array $arguments) => [
                Grid::make(4)->schema([
                    TextInput::make('name')->maxLength(60)->placeholder('Port '.(int) ($arguments['number'] ?? 0)),
                    Select::make('kind')->label('Type')->options(Port::KINDS)->placeholder('RJ45'),
                    TextInput::make('speed')->maxLength(20)->datalist(Port::SPEEDS)->placeholder('Usual'),
                    Select::make('poe')->label('PoE')->options(Port::POE)->placeholder('None'),
                    Select::make('technology')->options(Port::TECHNOLOGIES)->placeholder('Ethernet')
                        ->helperText('For SAN and storage.'),
                    Select::make('lag')->label('Link aggregation')->placeholder('None')->options(fn () => $this->lagOptions())
                        ->createOptionForm($this->lagFields(withPorts: false))
                        ->createOptionUsing(fn (array $data) => app(Ports::class)->addLag(auth()->user(), $this->asset, $data)->public_id),
                    Toggle::make('is_uplink')->label('Uplink')->inline(false),
                ]),
                Fieldset::make('VLANs')->columns(3)->schema([
                    Select::make('mode')->options(Port::MODES)->placeholder('Not recorded')->live(),
                    Select::make('native_vlan')->label(fn (Get $get) => in_array($get('mode'), ['trunk', 'hybrid'], true) ? 'Native (untagged) VLAN' : 'VLAN')
                        ->options(fn () => $this->vlanOptions())->searchable()->placeholder('None'),
                    Toggle::make('tagged_all')->label('Tags every VLAN')->inline(false)->live()
                        ->visible(fn (Get $get) => in_array($get('mode'), ['trunk', 'hybrid'], true)),
                    Select::make('tagged')->label('Tagged VLANs')->multiple()->searchable()->columnSpanFull()
                        ->options(fn () => $this->vlanOptions())
                        ->visible(fn (Get $get) => in_array($get('mode'), ['trunk', 'hybrid'], true) && ! $get('tagged_all')),
                ]),
                TextInput::make('note')->maxLength(255),
                ...($this->asset->network_role === 'patch_panel'
                    ? [$this->linkFields('', 'Front connects to'), $this->linkFields('rear_', 'Rear connects to')]
                    : [$this->linkFields('', 'Connected to')]),
            ])
            ->fillForm(function (array $arguments) {
                $number = (int) ($arguments['number'] ?? 0);
                $entry = PortPanel::for($this->asset)['ports'][$number] ?? null;
                $port = $entry['port'] ?? null;
                $connection = $entry['connection'] ?? null;

                return [
                    ...($port?->only(['name', 'kind', 'speed', 'poe', 'technology', 'is_uplink', 'mode', 'tagged_all', 'note']) ?? []),
                    'native_vlan' => $port?->nativeVlan?->public_id,
                    'tagged' => $port?->taggedVlans->pluck('public_id')->all() ?? [],
                    'lag' => $port?->lag?->public_id,
                    ...$this->linkFill($connection, ''),
                    ...$this->linkFill($entry['rear'] ?? null, 'rear_'),
                ];
            })
            ->action(function (array $data, array $arguments) {
                abort_unless($this->canManage(), 403);
                $number = (int) ($arguments['number'] ?? 0);
                abort_if($number < 1, 404);
                // A far port holds one connection: anything else on it is moved off.
                app(Ports::class)->save(auth()->user(), $this->asset, $number, $data, replace: true);
                Notification::make()->title('Port '.$number.' saved')->success()->send();
            });
    }

    /** The whole path one of this device's connections is part of, through any patch panels. */
    public function traceAction(): Action
    {
        return Action::make('trace')->label('Trace')->link()->size('sm')
            ->modalHeading('Cable path')->modalWidth('2xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalContent(fn (array $arguments) => view('network.cable-trace', [
                'hops' => app(CableTrace::class)->path(Connection::touching($this->asset)->where('public_id', $arguments['connection'] ?? '')->firstOrFail()),
            ]));
    }

    /** What a port (or one side of a patch panel port) connects to, and the cable. */
    private function linkFields(string $prefix, string $title): Fieldset
    {
        return Fieldset::make($title)->columns(2)->schema([
            Select::make($prefix.'far_asset')->label('Equipment')->placeholder('Nothing')->searchable()->live()
                ->options(fn () => $this->equipment())
                ->afterStateUpdated(fn (Set $set) => $set($prefix.'far_port', null)),
            Select::make($prefix.'far_port')->label('Its port')->searchable()
                ->visible(fn (Get $get) => filled($get($prefix.'far_asset')))
                ->options(function (Get $get) use ($prefix) {
                    $far = $this->farAsset($get($prefix.'far_asset'));
                    if (! $far) {
                        return [];
                    }
                    $named = $far->ports()->pluck('name', 'number');

                    return collect(range(1, max(1, (int) $far->port_count, (int) $far->ports()->max('number'))))
                        ->mapWithKeys(fn ($n) => [(string) $n => $named->get($n) ? "{$n}: {$named->get($n)}" : "Port {$n}"])->all();
                })
                ->placeholder('Not recorded'),
            NetworkForms::side($prefix.'far_side', 'Side of that panel')
                ->visible(fn (Get $get) => $this->farAsset($get($prefix.'far_asset'))?->network_role === 'patch_panel'),
            Select::make($prefix.'far_circuit')->label('Or a circuit')->placeholder('None')
                ->visible(fn (Get $get) => blank($get($prefix.'far_asset')))
                ->options(fn () => Circuit::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->with('vendor')->get()
                    ->mapWithKeys(fn (Circuit $c) => [$c->public_id => $c->label()])->all()),
            Group::make([NetworkForms::cable($prefix)])->columnSpanFull(),
        ]);
    }

    /** @return array<string, mixed> */
    private function linkFill(?Connection $connection, string $prefix): array
    {
        $there = $connection ? Connection::otherEnd($connection->endOf($this->asset)) : null;
        $far = $connection ? ($there === 'a' ? $connection->aAsset : $connection->zAsset) : null;

        return [
            $prefix.'far_asset' => $far?->public_id,
            $prefix.'far_port' => $connection && $connection->{$there.'_port_number'} !== null ? (string) $connection->{$there.'_port_number'} : null,
            $prefix.'far_side' => $connection ? $connection->sideOf($there) : 'front',
            $prefix.'far_circuit' => $connection ? ($there === 'a' ? $connection->aCircuit : $connection->zCircuit)?->public_id : null,
            ...NetworkForms::cableFill($connection, $prefix),
        ];
    }

    public function render(): View
    {
        $panel = PortPanel::for($this->asset);

        return view('livewire.network.port-map', [
            'panel' => $panel,
            'layout' => PortPanel::layout($this->asset, $panel['ports']),
            'canManage' => $this->canManage(),
            'lags' => $this->asset->lags()->with('ports')->get(),
            'macs' => $this->asset->macAddresses()->whereNotNull('port_id')->with('port')->get()->groupBy(fn (AssetMacAddress $mac) => $mac->port->number),
        ])->title($this->asset->networkName().' ports');
    }
}
