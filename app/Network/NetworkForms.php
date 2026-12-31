<?php

namespace App\Network;

use App\Models\Asset;
use App\Models\Circuit;
use App\Models\Connection;
use App\Models\IpAddress;
use App\Models\Location;
use App\Models\PrivateNetwork;
use App\Models\PublishedService;
use App\Models\Subnet;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Support\PublicIds;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The VLAN, subnet and address forms, shared by the list and subnet pages. Choices come from the record's own client.
 */
final class NetworkForms
{
    public static function organizationId(?int $recordOrganizationId = null): int
    {
        return $recordOrganizationId ?? app(Tenancy::class)->organization()->getKey();
    }

    /** @param  class-string  $model */
    private static function ofClient(string $model, int $organizationId): Builder
    {
        return $model::query()->withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId);
    }

    private static function location(int $organizationId, string $name = 'location_id'): Select
    {
        return Select::make($name)->label('Location')->placeholder('Any location')
            ->options(fn () => self::ofClient(Location::class, $organizationId)->whereNull('archived_at')->orderBy('name')->pluck('name', 'public_id'))
            ->publicIds(Location::class);
    }

    /** Several of the client's locations, none meaning every location. */
    private static function locations(int $organizationId): Select
    {
        return Select::make('location_ids')->label('Locations')->multiple()->placeholder('Every location')
            ->options(fn () => self::ofClient(Location::class, $organizationId)->whereNull('archived_at')->orderBy('name')->pluck('name', 'public_id'))
            ->publicIds(Location::class);
    }

    /**
     * A VLAN or subnet's own locations, for a form, by public id.
     *
     * @return list<string>
     */
    public static function locationsFill(Vlan|Subnet $record): array
    {
        return $record->locations()->pluck('locations.public_id')->all();
    }

    private static function equipment(string $name, int $organizationId): Select
    {
        return Select::make($name)->label('Equipment')->placeholder('None')->searchable()
            ->options(fn () => self::ofClient(Asset::class, $organizationId)->with('manufacturer')->orderBy('asset_tag')->limit(1000)->get()
                ->mapWithKeys(fn (Asset $a) => [$a->public_id => trim(implode(' ', array_filter([$a->asset_tag, $a->name, $a->manufacturer?->name, $a->model]))) ?: 'Equipment']))
            ->publicIds(Asset::class);
    }

    /**
     * The circuit form: its type first, then the ends that type has.
     *
     * @return list<Component>
     */
    public static function circuit(?Circuit $circuit = null): array
    {
        $organizationId = self::organizationId($circuit?->organization_id);
        $provided = fn (Get $get) => ! $get('owned');

        return [
            Radio::make('kind')->label('Type')->options(Circuit::KINDS)->descriptions(Circuit::EXPLAINED)->columns(['default' => 1, 'sm' => 2])
                ->required()->default('internet')->live()
                ->afterStateUpdated(function (Set $set, ?string $state) {
                    $set('private_network_id', null);
                    in_array($state, Circuit::OWNABLE, true) || $set('owned', false);
                }),
            self::circuitEnd('a', $organizationId),
            self::circuitNetwork($organizationId),
            self::circuitEnd('z', $organizationId),
            Select::make('internet_service')->label('Internet service')->options(Circuit::INTERNET_SERVICES)->placeholder('Not recorded')
                ->visible(fn (Get $get) => $get('kind') === 'internet')
                ->helperText('Dedicated is capacity of your own, usually with a promised repair time. Broadband is shared, such as cable or home fiber.'),
            Fieldset::make('Cellular')->columns(3)->visible(fn (Get $get) => $get('kind') === 'cellular')->schema([
                TextInput::make('line_number')->label('Line')->tel()->maxLength(50),
                TextInput::make('imei')->label('IMEI')->maxLength(32),
                TextInput::make('sim_iccid')->label('SIM')->maxLength(32)->helperText('The ICCID.'),
            ]),
            Toggle::make('owned')->label('We own it')->live()
                ->visible(fn (Get $get) => in_array($get('kind'), Circuit::OWNABLE, true))
                ->helperText('For a run with no provider, such as fiber between two of your buildings.'),
            Grid::make(3)->schema([
                Select::make('vendor_id')->label('Provider')->required()->searchable()
                    ->visible($provided)
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class)
                    ->helperText('From Vendors.'),
                Select::make('status')->options(Circuit::STATUSES)->required()->default('active')->selectablePlaceholder(false)->live(),
                DatePicker::make('planned_install_on')->label('Planned install')->visible(fn (Get $get) => $get('status') === 'planned'),
                DatePicker::make('disconnected_on')->label('Disconnected')->visible(fn (Get $get) => $get('status') === 'disconnected'),
                TextInput::make('circuit_id')->label('Circuit ID')->maxLength(255)->helperText(fn (Get $get) => $get('owned') ? 'Your own reference, if it has one.' : 'The provider\'s.'),
                TextInput::make('secondary_circuit_id')->label('Secondary circuit ID')->maxLength(255)->helperText('A second reference, such as a Local ID.'),
                TextInput::make('speed')->maxLength(60)->placeholder('1 Gbps / 1 Gbps'),
                DatePicker::make('installed_on')->label('Installed'),
            ]),
            Grid::make(2)->schema([
                Select::make('subnet_id')->label('IP block')->placeholder('None')->searchable()
                    ->options(fn () => self::ofClient(Subnet::class, $organizationId)->orderBy('version')->orderBy('range_start')->get()
                        ->mapWithKeys(fn (Subnet $s) => [$s->public_id => $s->label()]))
                    ->publicIds(Subnet::class)
                    ->helperText('The subnet holding its public addresses, with the gateway and which address is on which equipment.'),
                TextInput::make('support_phone')->visible($provided)->label('Support phone')->tel()->maxLength(50)->helperText('Empty uses the provider\'s Support contact.'),
                Select::make('upstream_circuit_id')->label('Internet through')->placeholder('Its own')->searchable()
                    ->options(fn () => self::ofClient(Circuit::class, $organizationId)->with('vendor')->whereKeyNot($circuit?->getKey() ?? 0)->get()
                        ->mapWithKeys(fn (Circuit $c) => [$c->public_id => $c->label()]))
                    ->publicIds(Circuit::class)
                    ->helperText('For a location that reaches the internet over another location\'s circuit.'),
                Select::make('replaces_circuit_id')->label('Replaces')->placeholder('None')->searchable()
                    ->options(fn () => self::ofClient(Circuit::class, $organizationId)->with(['vendor', 'aLocation', 'aAsset.location', 'zLocation', 'zAsset.location'])->whereKeyNot($circuit?->getKey() ?? 0)->get()
                        ->mapWithKeys(fn (Circuit $c) => [$c->public_id => implode(' at ', array_filter([$c->label(), $c->endLocations()->first()?->name]))])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all())
                    ->publicIds(Circuit::class)
                    ->rule(fn () => fn (string $attribute, mixed $value, Closure $fail) => ! Circuits::loops($circuit, (int) self::ofClient(Circuit::class, $organizationId)->where('public_id', (string) $value)->value('id'), 'replaces_circuit_id')
                        || $fail(Circuits::REPLACES_LOOP))
                    ->helperText('The older circuit this one takes over from. Each one\'s page links to the other.'),
                TextInput::make('account_number')->visible($provided)->label('Account number')->maxLength(100)->helperText('The provider\'s account number.'),
                TextInput::make('billing_account_number')->visible($provided)->label('Billing account number')->maxLength(100)->helperText('When the provider bills several circuits under one account.'),
                TextInput::make('internal_account_number')->visible($provided)->label('Internal account number')->maxLength(100)->helperText('Your own reference, such as a cost center or GL account.'),
                TextInput::make('monthly_cost')->visible($provided)->label('Monthly cost')->numeric()->minValue(0)->prefix('$'),
            ]),
            Textarea::make('notes')->rows(2)
                ->helperText(fn (Get $get) => $get('owned') ? 'Such as the strand count and how deep it is buried.' : null),
        ];
    }

    /**
     * One end of a circuit, shown while its type has that end and no private network stands in for it: where it is, asked
     * for when the type needs it, and the equipment it lands on, which gives the location when it is at one.
     *
     * @param  string  $end  a or z
     */
    private static function circuitEnd(string $end, int $organizationId): Fieldset
    {
        $missing = fn (Get $get) => Circuit::missingEnds((string) $get('kind'), [])[$end] ?? null;
        $needed = fn (Get $get) => $missing($get) !== null && ! self::isPlaced($get("{$end}_asset_id"), $organizationId);

        return Fieldset::make(fn (Get $get) => Circuit::ENDS[$get('kind')][$end] ?? '')->columns(2)
            ->visible(fn (Get $get) => isset(Circuit::ENDS[$get('kind')][$end])
                && ($end === 'a' || ! isset(PrivateNetwork::KINDS[$get('kind')]) || blank($get('private_network_id'))))
            ->schema([
                self::location($organizationId, "{$end}_location_id")->placeholder(fn (Get $get) => $needed($get) ? 'Pick a location' : 'Not recorded')
                    ->required($needed)
                    ->validationMessages(['required' => $missing]),
                self::equipment("{$end}_asset_id", $organizationId)->live()
                    ->helperText('What it lands on: a firewall, router or switch. Equipment at a location is enough by itself.'),
            ]);
    }

    /** The private network an MPLS or VPLS circuit runs into. */
    private static function circuitNetwork(int $organizationId): Select
    {
        return Select::make('private_network_id')->label('Private network')->placeholder('None')->live()
            ->visible(fn (Get $get) => isset(PrivateNetwork::KINDS[$get('kind')]))
            ->options(fn (Get $get) => self::ofClient(PrivateNetwork::class, $organizationId)->where('kind', $get('kind'))->orderBy('name')->pluck('name', 'public_id')->all())
            ->publicIds(PrivateNetwork::class)
            ->createOptionModalHeading('Add a private network')
            ->createOptionForm([
                self::privateNetworkName($organizationId),
                Textarea::make('notes')->rows(2),
            ])
            ->createOptionUsing(fn (array $data, Get $get) => app(PrivateNetworks::class)->add(auth()->user(), [...$data, 'kind' => $get('kind')])->public_id)
            ->helperText('The network it shares with other locations. Leave it empty when the circuit joins two locations directly.');
    }

    /** Whether the equipment chosen in a select, by public id, is the client's and at a location. */
    private static function isPlaced(mixed $publicId, int $organizationId): bool
    {
        return filled($publicId) && self::ofClient(Asset::class, $organizationId)->where('public_id', (string) $publicId)->whereNotNull('location_id')->exists();
    }

    private static function privateNetworkName(int $organizationId, ?PrivateNetwork $network = null): TextInput
    {
        return TextInput::make('name')->required()->maxLength(120)->placeholder('Acme WAN')
            ->rule(fn () => fn (string $attribute, mixed $value, Closure $fail) => ! PrivateNetwork::nameTaken($organizationId, (string) $value, $network)
                || $fail('There is already a private network with that name.'));
    }

    /** @return list<Component> */
    public static function privateNetwork(?PrivateNetwork $network = null): array
    {
        $organizationId = self::organizationId($network?->organization_id);
        $inUse = $network?->circuits()->exists() ?? false;

        return [
            self::privateNetworkName($organizationId, $network),
            Select::make('kind')->label('Type')->options(PrivateNetwork::KINDS)->required()->default('mpls')->selectablePlaceholder(false)
                ->disabled($inUse)->helperText($inUse ? 'Circuits are on it, so its type stays as it is.' : null),
            Textarea::make('notes')->rows(2),
        ];
    }

    /**
     * A published service on $circuit: what an external address fronts and on which ports.
     *
     * @return list<Component>
     */
    public static function publishedService(Circuit $circuit): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('ADFS')->helperText('The host or service.'),
                Select::make('kind')->options(PublishedService::KINDS)->required()->default('nat')->selectablePlaceholder(false),
                TextInput::make('external_address')->label('External address')->maxLength(45)
                    ->helperText($circuit->subnet ? 'In '.$circuit->subnet->network.'.' : 'The public address.'),
                TextInput::make('internal_address')->label('Internal address')->maxLength(255)->helperText('An address or host name, tracked or not.'),
                TextInput::make('ports')->maxLength(255)->placeholder('TCP 80, 443'),
                self::equipment('asset_id', $circuit->organization_id)->helperText('The internal host, when it is tracked.'),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    /**
     * A connection from a port on $asset to the other end: equipment and a port, or a circuit.
     *
     * @return list<Component>
     */
    public static function connection(Asset $asset): array
    {
        return [
            Grid::make(2)->schema(array_values(array_filter([
                TextInput::make('port')->label('Port here')->maxLength(60)->placeholder($asset->network_role === 'patch_panel' ? '12' : 'Gi1/0/24'),
                $asset->network_role === 'patch_panel' ? self::side('side', 'Side of this panel') : null,
            ]))),
            Fieldset::make('Other end')->columns(2)->schema([
                self::equipment('other_asset_id', $asset->organization_id)
                    ->requiredWithout('other_circuit_id')->validationMessages(['required_without' => 'Choose the equipment or the circuit at the other end.'])
                    ->options(fn () => self::ofClient(Asset::class, $asset->organization_id)->whereKeyNot($asset->getKey())->with('manufacturer')->orderBy('asset_tag')->limit(1000)->get()
                        ->mapWithKeys(fn (Asset $a) => [$a->public_id => trim(implode(' ', array_filter([$a->asset_tag, $a->name, $a->manufacturer?->name, $a->model]))) ?: 'Equipment'])),
                TextInput::make('other_port')->label('Its port')->maxLength(60)->placeholder('port 3'),
                self::side('other_side', 'Side of that panel')->visible(fn (Get $get) => self::isPanel($get('other_asset_id'))),
                Select::make('other_circuit_id')->label('Or a circuit')->placeholder('None')->helperText('Used when no equipment is chosen.')
                    ->options(fn () => self::ofClient(Circuit::class, $asset->organization_id)->with('vendor')->get()->mapWithKeys(fn (Circuit $c) => [$c->public_id => $c->label()]))
                    ->publicIds(Circuit::class),
            ]),
            self::cable(),
            TextInput::make('note')->maxLength(255)->placeholder('VLANs 10, 20 tagged; 1 untagged'),
        ];
    }

    /** The cable itself: type, color, length and label. */
    public static function cable(string $prefix = ''): Fieldset
    {
        return Fieldset::make('Cable')->columns(5)->schema([
            Select::make($prefix.'cable_type')->label('Type')->options(Connection::CABLE_TYPES)->placeholder('Not recorded'),
            Select::make($prefix.'cable_color')->label('Color')->options(Connection::CABLE_COLORS)->placeholder('Not recorded'),
            TextInput::make($prefix.'cable_length')->label('Length')->numeric()->minValue(0)->maxValue(99999),
            Select::make($prefix.'cable_length_unit')->label('Unit')->options(Connection::LENGTH_UNITS)->default('m')->selectablePlaceholder(false),
            TextInput::make($prefix.'cable_label')->label('Label')->maxLength(60),
        ]);
    }

    /** The cable fields of a form, ready to fill a connection. @return array<string, mixed> */
    public static function cableData(array $data, string $prefix = ''): array
    {
        $type = $data[$prefix.'cable_type'] ?? null;
        $color = $data[$prefix.'cable_color'] ?? null;
        $length = filled($data[$prefix.'cable_length'] ?? null) ? round((float) $data[$prefix.'cable_length'], 2) : null;
        $label = trim((string) ($data[$prefix.'cable_label'] ?? ''));

        return [
            'cable_type' => array_key_exists((string) $type, Connection::CABLE_TYPES) ? $type : null,
            'cable_color' => array_key_exists((string) $color, Connection::CABLE_COLORS) ? $color : null,
            'cable_length' => $length,
            'cable_length_unit' => $length === null ? null : (($data[$prefix.'cable_length_unit'] ?? 'm') === 'ft' ? 'ft' : 'm'),
            'cable_label' => $label === '' ? null : mb_substr($label, 0, 60),
        ];
    }

    /** A connection's cable, for a form. @return array<string, mixed> */
    public static function cableFill(?Connection $connection, string $prefix = ''): array
    {
        return [
            $prefix.'cable_type' => $connection?->cable_type, $prefix.'cable_color' => $connection?->cable_color, $prefix.'cable_length' => $connection?->cable_length,
            $prefix.'cable_length_unit' => $connection?->cable_length_unit ?? 'm', $prefix.'cable_label' => $connection?->cable_label,
        ];
    }

    public static function side(string $name, string $label): Select
    {
        return Select::make($name)->label($label)->options(Connection::SIDES)->default('front')->selectablePlaceholder(false)
            ->helperText('Front for patch cords, rear for the runs punched down behind it.');
    }

    /** Whether the equipment chosen in a select (by public id or key) is a patch panel. */
    public static function isPanel(mixed $value): bool
    {
        if (blank($value)) {
            return false;
        }
        // The company scope stays: another company's equipment is never looked up, even to say what it is.
        $asset = Asset::withoutGlobalScope(OrganizationScope::class)->where(is_numeric($value) ? 'id' : 'public_id', $value)->first();

        return $asset?->network_role === 'patch_panel';
    }

    /** @return list<Component> */
    public static function vlan(?Vlan $vlan = null): array
    {
        $organizationId = self::organizationId($vlan?->organization_id);

        return [
            Grid::make(3)->schema([
                TextInput::make('number')->required()->integer()->minValue(1)->maxValue(4094)
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($vlan, $organizationId, $get) {
                        if (Vlan::numberTaken($organizationId, (int) $value, PublicIds::keys(Location::class, (array) $get('location_ids')), $vlan)) {
                            $fail('That VLAN number is already used at one of these locations.');
                        }
                    }),
                TextInput::make('name')->required()->maxLength(120)->columnSpan(2),
            ]),
            self::locations($organizationId)->helperText('Every location it reaches, such as each site on a fiber ring. Leave empty for every location.'),
            Textarea::make('description')->rows(2),
        ];
    }

    /** @return list<Component> */
    public static function subnet(?Subnet $subnet = null): array
    {
        $organizationId = self::organizationId($subnet?->organization_id);
        $cidr = fn (Get $get) => rescue(fn () => Cidr::parse((string) $get('network')), null, false);
        $inside = fn (string $what) => fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($cidr, $get, $what) {
            if (Cidr::pack((string) $value) === null) {
                $fail("Enter the {$what} as an address, such as 10.0.5.1.");
            } elseif (($network = $cidr($get)) && ! $network->contains((string) $value)) {
                $fail("The {$what} has to be inside {$network}.");
            }
        };

        return [
            Grid::make(2)->schema([
                TextInput::make('network')->label('Network')->required()->maxLength(50)->placeholder('10.0.5.0/24')
                    ->helperText('IPv4 or IPv6, in CIDR form.')
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($subnet, $organizationId, $get) {
                        try {
                            $network = Cidr::parse((string) $value);
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());

                            return;
                        }
                        $vlan = PublicIds::key(Vlan::class, $get('vlan_id'));
                        $at = $vlan !== null
                            ? self::ofClient(Vlan::class, $organizationId)->whereKey($vlan)->first()?->locations()->pluck('locations.id')->all() ?? []
                            : PublicIds::keys(Location::class, (array) $get('location_ids'));
                        if ($other = Subnet::overlapping($organizationId, $network, $at, $subnet)) {
                            $fail("{$other->network} is already recorded at one of these locations, as {$other->name}.");
                        }
                    }),
                TextInput::make('name')->required()->maxLength(120)->placeholder('Office LAN'),
                Select::make('vlan_id')->label('VLAN')->placeholder('None')->live()
                    ->options(fn () => self::ofClient(Vlan::class, $organizationId)->orderBy('number')->get()->mapWithKeys(fn (Vlan $v) => [$v->public_id => $v->label()]))
                    ->publicIds(Vlan::class)
                    ->helperText('A subnet on a VLAN is at the VLAN\'s locations.'),
                self::locations($organizationId)->hidden(fn (Get $get) => filled($get('vlan_id'))),
                TextInput::make('gateway')->maxLength(45)->placeholder('10.0.5.1')->rule($inside('gateway')),
                TextInput::make('dns_servers')->label('DNS servers')->maxLength(255)->placeholder('10.0.5.10, 1.1.1.1'),
                TextInput::make('dhcp_start')->label('DHCP pool from')->maxLength(45)->rule($inside('start of the pool'))->requiredWith('dhcp_end'),
                TextInput::make('dhcp_end')->label('DHCP pool to')->maxLength(45)->requiredWith('dhcp_start')
                    ->rule($inside('end of the pool'))
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        $start = Cidr::pack((string) $get('dhcp_start'));
                        $end = Cidr::pack((string) $value);
                        if ($start !== null && $end !== null && (strlen($start) !== strlen($end) || $end < $start)) {
                            $fail('The pool has to end after it starts.');
                        }
                    }),
            ]),
            Textarea::make('description')->rows(2),
        ];
    }

    /** @return list<Component> */
    public static function address(Subnet $subnet, ?IpAddress $ip = null): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('address')->required()->maxLength(45)
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($subnet, $ip) {
                        $packed = Cidr::pack((string) $value);
                        if ($packed === null) {
                            $fail('Enter an address, such as 10.0.5.20.');
                        } elseif (! $subnet->cidr()->contains((string) $value)) {
                            $fail("The address has to be inside {$subnet->network}.");
                        } elseif (IpAddress::withoutGlobalScope(OrganizationScope::class)->where('subnet_id', $subnet->id)->where('packed', $packed)->whereKeyNot($ip?->getKey() ?? 0)->exists()) {
                            $fail('That address is already recorded.');
                        }
                    }),
                Select::make('kind')->options(IpAddress::KINDS)->default('static')->required()->selectablePlaceholder(false),
                self::equipment('asset_id', $subnet->organization_id),
                Select::make('virtual_machine_id')->label('Or virtual machine')->placeholder('None')->searchable()
                    ->options(fn () => self::ofClient(VirtualMachine::class, $subnet->organization_id)->active()->orderBy('name')->limit(1000)->pluck('name', 'public_id'))
                    ->publicIds(VirtualMachine::class),
                TextInput::make('holder')->label('Or what holds it')->maxLength(255)->placeholder('Printer in reception'),
                TextInput::make('hostname')->maxLength(255),
                TextInput::make('note')->maxLength(255),
            ]),
        ];
    }

    /** Text fields trimmed, empty ones null. */
    public static function clean(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }
}
