<?php

namespace App\Livewire\Network;

use App\Filament\Action;
use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\IpAddress;
use App\Models\PowerCircuit;
use App\Models\PublishedService;
use App\Models\Rack;
use App\Network\Cables;
use App\Network\CableTrace;
use App\Network\NetworkForms;
use App\Network\PortPanel;
use App\Network\Ports;
use App\Network\Power;
use App\Network\RackPlacement;
use App\Support\PublicIds;
use App\Tenancy\OrganizationScope;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * The network side of a piece of equipment, on its page: its role, its
 * addresses, the circuits that land on it, what circuits publish to it, and its connections. Shown with the Network feature and
 * network.view; changed with network.manage.
 */
class EquipmentNetwork extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Asset $asset;

    private function canManage(): bool
    {
        return auth()->user()->can('network.manage');
    }

    public function setRoleAction(): Action
    {
        // Its role is its type now (Switch, Firewall, UPS...), changed on the equipment's form; this sets the port count.
        return Action::make('setRole')->label(fn () => $this->asset->port_count ? 'Ports' : 'Set ports')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema([
                TextInput::make('port_count')->label('Ports')->integer()->minValue(1)->maxValue(512)->placeholder('48')
                    ->helperText('Draws its ports as a panel, each showing what it connects to.'),
            ])
            ->fillForm(fn () => ['port_count' => $this->asset->port_count])
            ->action(fn (array $data) => app(Ports::class)->setCount(auth()->user(), $this->asset, $data['port_count'] ?? null));
    }

    public function placeInRackAction(): Action
    {
        return Action::make('placeInRack')->label(fn () => $this->asset->rack_id ? 'Move in rack' : 'Place in rack')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema(RackPlacement::fields(equipment: true, racks: fn () => Rack::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)
                ->with(['location', 'room'])->orderBy('name')->get()
                ->mapWithKeys(fn (Rack $r) => [$r->public_id => collect([$r->name, $r->room?->name, $r->location?->name])->filter()->join(', ')])))
            ->fillForm(fn () => ['rack_id' => $this->asset->rack?->public_id, 'rack_u' => $this->asset->rack_u, 'rack_units' => $this->asset->rack_units ?? 1,
                'rack_depth' => $this->asset->rack_depth, 'rack_face' => $this->asset->rack_face ?? 'front', 'rack_side' => $this->asset->rack_side, 'rack_role' => $this->asset->rack_role])
            ->action(function (array $data, RackPlacement $placement) {
                $rack = filled($data['rack_id'] ?? null) ? Rack::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->where('public_id', $data['rack_id'])->first() : null;
                if (! $rack) {
                    $placement->remove(auth()->user(), $this->asset);

                    return;
                }
                try {
                    $warning = $placement->fromForm(auth()->user(), $this->asset, $rack, $data);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['mountedActions.0.data.rack_u' => $e->errors()['rack_u'] ?? $e->getMessage()]);
                }
                Notification::make()->title('Placed in '.$rack->name)->body($warning)->{$warning ? 'warning' : 'success'}()->send();
            });
    }

    public function powerAction(): Action
    {
        return Action::make('power')->label('Power')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->modalDescription('What it draws, and for a UPS or PDU what it can supply. Both optional.')
            ->schema([
                TextInput::make('power_watts')->label('Draws')->suffix('W')->integer()->minValue(0)->maxValue(100000),
                TextInput::make('power_capacity_w')->label('Can supply')->suffix('W')->integer()->minValue(0)->maxValue(1000000)
                    ->visible(fn () => in_array($this->asset->network_role, Asset::POWER_TYPES, true))
                    ->helperText('A UPS\'s rating in watts, or a PDU\'s.'),
            ])
            ->fillForm(fn () => $this->asset->only(['power_watts', 'power_capacity_w']))
            ->action(fn (array $data) => app(Power::class)->saveDraw(auth()->user(), $this->asset, $data));
    }

    public function addFeedAction(): Action
    {
        return Action::make('addFeed')->label('Add power feed')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema([
                Select::make('source')->label('Fed from')->required()->searchable()
                    ->options(fn () => [
                        'UPS and PDUs' => Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)
                            ->ofTypes(Asset::POWER_TYPES)->whereKeyNot($this->asset->getKey())->orderBy('asset_tag')->get()
                            ->mapWithKeys(fn (Asset $a) => ['asset:'.$a->public_id => $a->networkName()])->all(),
                        'Power circuits' => PowerCircuit::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->with('room.location')->orderBy('name')->get()
                            ->mapWithKeys(fn (PowerCircuit $c) => ['circuit:'.$c->public_id => $c->name.' ('.$c->room?->name.', '.$c->room?->location?->name.')'])->all(),
                    ])
                    ->helperText('Equipment whose type is UPS or PDU is listed here; power circuits are added on a room\'s page.'),
                TextInput::make('outlet')->maxLength(20)->placeholder('3'),
                Select::make('side')->label('Side')->options(['A' => 'A', 'B' => 'B'])->placeholder('Only one supply')
                    ->helperText('For equipment with two power supplies.'),
            ])
            ->action(function (array $data) {
                [$kind, $publicId] = explode(':', (string) $data['source'], 2) + [null, null];
                $source = ($kind === 'asset' ? Asset::withoutGlobalScope(OrganizationScope::class) : PowerCircuit::withoutGlobalScope(OrganizationScope::class))
                    ->where('organization_id', $this->asset->organization_id)->where('public_id', $publicId)->firstOrFail();
                app(Power::class)->addFeed(auth()->user(), $this->asset, $source, $data['outlet'] ?? null, $data['side'] ?? null);
                Notification::make()->title('Power feed added')->success()->send();
            });
    }

    public function removeFeedAction(): Action
    {
        return Action::make('removeFeed')->label('Remove')->iconButton()->icon('heroicon-o-x-mark')->tooltip('Remove')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Remove this power feed?')
            ->action(fn (array $arguments) => app(Power::class)->removeFeed(auth()->user(), $this->asset->powerFeeds()->where('public_id', (string) ($arguments['feed'] ?? ''))->firstOrFail()));
    }

    public function connectAction(): Action
    {
        return $this->connectionAction('connect')->label('Add connection')->color('gray')->size('sm');
    }

    public function editConnectionAction(): Action
    {
        return $this->connectionAction('editConnection')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->tooltip('Edit');
    }

    private function connectionAction(string $name): Action
    {
        return Action::make($name)->modalWidth('2xl')
            ->visible(fn () => $this->canManage())
            ->schema(fn () => NetworkForms::connection($this->asset))
            ->fillForm(function (array $arguments) {
                $connection = $this->connection($arguments);
                if (! $connection) {
                    return [];
                }
                $here = $connection->endOf($this->asset);
                $there = Connection::otherEnd($here);

                return [
                    'port' => $connection->{$here.'_port'}, 'side' => $connection->sideOf($here), 'note' => $connection->note, ...NetworkForms::cableFill($connection),
                    'other_asset_id' => $connection->{$there.'_asset_id'}, 'other_port' => $connection->{$there.'_port'}, 'other_side' => $connection->sideOf($there),
                    'other_circuit_id' => $connection->{$there.'_circuit_id'},
                ];
            })
            ->modalHeading(fn (array $arguments) => isset($arguments['connection']) ? 'Edit connection' : 'Add connection')
            ->action(function (array $data, array $arguments) {
                app(Cables::class)->connect(auth()->user(), $this->asset, $data, $this->connection($arguments));
                Notification::make()->title('Connection saved')->success()->send();
            });
    }

    /** Which console server port this device's console port is cabled to; one per device. */
    public function consoleAction(): Action
    {
        return Action::make('console')->label('Console')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage() && $this->asset->network_role !== 'console_server')
            ->modalHeading(fn () => 'Console port of '.$this->asset->networkName())
            ->modalDescription('The console server port its serial or management console is cabled to.')
            ->schema([
                Select::make('server')->label('Console server')->placeholder('Not connected')->live()
                    ->options(fn () => Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)->active()
                        ->ofTypes(['console_server'])->orderBy('asset_tag')->get()->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName()]))
                    ->helperText('Equipment of the Console server type.'),
                Select::make('port')->label('Its port')->required(fn (Get $get) => filled($get('server')))->visible(fn (Get $get) => filled($get('server')))
                    ->options(fn (Get $get) => ($server = $this->consoleServer($get('server')))
                        ? collect(range(1, max(1, (int) $server->port_count)))->mapWithKeys(fn ($n) => [(string) $n => 'Port '.$n])->all() : []),
                TextInput::make('cable_label')->label('Cable label')->maxLength(60)->visible(fn (Get $get) => filled($get('server'))),
            ])
            ->fillForm(function () {
                $connection = $this->consoleConnection();
                $there = $connection ? Connection::otherEnd($connection->endOf($this->asset)) : null;

                return $connection ? ['server' => ($there === 'a' ? $connection->aAsset : $connection->zAsset)?->public_id,
                    'port' => (string) $connection->{$there.'_port_number'}, 'cable_label' => $connection->cable_label] : [];
            })
            ->action(function (array $data) {
                $server = $this->consoleServer($data['server'] ?? null);
                if (! $server) {
                    app(Cables::class)->console(auth()->user(), $this->asset, null);
                    Notification::make()->title('Console connection removed')->success()->send();

                    return;
                }
                $number = (int) $data['port'];
                // A console server port takes one device: another device's cable on it is moved off.
                app(Cables::class)->console(auth()->user(), $this->asset, $server, $number, $data['cable_label'] ?? null, replace: true);
                Notification::make()->title('Console on '.$server->networkName().' port '.$number)->success()->send();
            });
    }

    private function consoleServer(?string $publicId): ?Asset
    {
        return $publicId ? Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->asset->organization_id)
            ->ofTypes(['console_server'])->where('public_id', $publicId)->first() : null;
    }

    /** This device's connection to a console server port, if any. */
    private function consoleConnection(): ?Connection
    {
        return Cables::consoleOf($this->asset);
    }

    /** The whole path a connection is part of, through any patch panels. */
    public function traceAction(): Action
    {
        return Action::make('trace')->label('Trace')->link()->size('sm')
            ->modalHeading('Cable path')->modalWidth('2xl')->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalContent(fn (array $arguments) => view('network.cable-trace', ['hops' => app(CableTrace::class)->path($this->connection($arguments) ?? abort(404))]));
    }

    public function disconnectAction(): Action
    {
        return Action::make('disconnect')->label('Delete')->color('danger')->iconButton()->icon('heroicon-o-trash')->tooltip('Delete')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Delete this connection?')
            ->modalDescription('Only the record goes; nothing is unplugged. The activity log keeps its history.')
            ->modalSubmitActionLabel('Delete')
            ->action(function (array $arguments) {
                if ($connection = $this->connection($arguments)) {
                    app(Cables::class)->disconnect(auth()->user(), $connection);
                }
                Notification::make()->title('Connection deleted')->success()->send();
            });
    }

    /** One of this asset's connections, by the public id in the action's arguments. */
    private function connection(array $arguments): ?Connection
    {
        $key = PublicIds::key(Connection::class, $arguments['connection'] ?? null);

        return $key ? Connection::touching($this->asset)->find($key) : null;
    }

    public function render(): View
    {
        return view('livewire.network.equipment-network', [
            'addresses' => IpAddress::with('subnet')->where('asset_id', $this->asset->getKey())->orderBy('packed')->get(),
            'circuits' => Circuit::with('vendor')->where(fn ($q) => $q->where('a_asset_id', $this->asset->getKey())->orWhere('z_asset_id', $this->asset->getKey()))->get(),
            'published' => PublishedService::with('circuit.vendor')->where('asset_id', $this->asset->getKey())->orderBy('external_address')->get(),
            'panel' => $this->asset->port_count ? PortPanel::for($this->asset) : null,
            'feeds' => $this->asset->powerFeeds()->with(['source', 'circuit'])->get(),
            'powers' => in_array($this->asset->network_role, Asset::POWER_TYPES, true) ? $this->asset->poweredFeeds()->with('asset')->get() : collect(),
            'console' => $this->asset->network_role === 'console_server' ? null : $this->consoleConnection(),
            'connections' => Connection::touching($this->asset)->with(['aAsset', 'zAsset', 'aCircuit.vendor', 'zCircuit.vendor'])->orderBy('id')->get(),
        ]);
    }
}
