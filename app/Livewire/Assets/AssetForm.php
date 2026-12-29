<?php

namespace App\Livewire\Assets;

use App\Assets\AssetCondition;
use App\Assets\AssetStatus;
use App\Assets\Lifecycle;
use App\Assets\MacAddress;
use App\Assets\MakeIdentifiers;
use App\Assets\SaveAsset;
use App\Assets\TypeSpecs;
use App\Assets\WarrantyContracts;
use App\Catalog\CustomValues;
use App\Catalog\ModelMatch;
use App\Catalog\OrganizationLists;
use App\Catalog\TypesAndMakes;
use App\Catalog\Vendors;
use App\Filament\Action;
use App\Livewire\Concerns\UsesPhoneHandOff;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetMacAddress;
use App\Models\AssetTagRange;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Cluster;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\PhoneHandOff;
use App\Models\Port;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Status;
use App\Models\Tenant;
use App\Models\Vendor;
use App\Models\WarrantyContract;
use App\Network\RackPlacement;
use App\Network\Rooms;
use App\Support\PublicIds;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Add or edit one piece of equipment. Creating needs assets.create, editing
 * assets.update (the routes check both, and save checks again). Status here
 * is only what a person sets by hand; assignment and disposal have their own
 * flows.
 */
#[Layout('layouts::tenant')]
class AssetForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use UsesPhoneHandOff;

    public ?Asset $asset = null;

    /** Someone to hand the new equipment to once saved, from "Add equipment for" on their page. */
    #[Locked]
    public ?string $forEmployee = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The device catalog entry chosen for this equipment, by public id. */
    #[Locked]
    public ?string $catalogEntry = null;

    /** Whether the type was picked by someone, rather than the form's starting Laptop; only a picked type narrows the catalog. */
    public bool $typePicked = false;

    /** Catalog entries dismissed with "Not this one", so they are not offered again on this form. @var list<string> */
    public array $catalogDismissed = [];

    /** The field a new form opens in, decided once it is filled; the attribute only counts on the first render. */
    private ?string $autofocus = null;

    /** From the rack walkthrough: the rack, U and face the new equipment goes in once saved. @var array{rack: string, u: int, face: string}|null */
    #[Locked]
    public ?array $placeIn = null;

    public function mount(?Asset $asset = null): void
    {
        $this->asset = $asset?->exists ? $asset : null;

        if ($this->asset === null && app(Tenancy::class)->viewingAllOrganizations()) {
            Notification::make()->title('Pick a client in the switcher first')->warning()->send();
            $this->redirectRoute('assets.index');

            return;
        }

        if ($this->asset === null && filled($for = request()->query('for'))) {
            $this->forEmployee = $this->assignee($for)?->public_id;
        }

        $this->typePicked = $this->asset !== null;
        $this->catalogEntry = $this->asset?->device_model_id ? DeviceModel::whereKey($this->asset->device_model_id)->value('public_id') : null;

        $this->form->fill($this->asset
            ? [...$this->asset->only(self::FIELDS), 'condition' => $this->asset->condition?->value,
                'purchased_at' => $this->asset->purchased_at?->toDateString(), 'end_of_life_on' => $this->asset->end_of_life_on?->toDateString(),
                'warranty_expires_at' => $this->asset->warranty_expires_at?->toDateString(),
                'specs' => $this->asset->specs ?? [], 'identifiers' => $this->asset->identifiers ?? [], 'custom' => $this->asset->custom ?? [],
                'mac_addresses' => $this->asset->macAddresses()->with('port')->get()->map(fn (AssetMacAddress $mac) => ['id' => $mac->public_id, 'address' => $mac->formatted(), 'label' => $mac->label, 'port' => $mac->port?->number])->all()]
            : [
                'status_id' => Status::forRole('available')->getKey(),
                'asset_type_id' => AssetType::whereNull('tenant_id')->where('key', 'laptop')->value('id'),
                'asset_tag_series_id' => AssetTagSeries::active()->numbered()->where('default_for_user_id', auth()->id())->value('id'),
                'asset_tag' => request()->query('tag'),   // from a scan that found nothing
                'mac_addresses' => ($mac = MacAddress::normalize(request()->query('mac'))) ? [['id' => null, 'address' => $mac, 'label' => null]] : [],
            ]);

        if ($this->asset === null && filled(request()->query('rack')) && auth()->user()->can('network.manage')
            && ($rack = Rack::where('public_id', request()->query('rack'))->first())) {
            $this->placeIn = ['rack' => $rack->public_id, 'u' => max(1, min($rack->height_u, (int) request()->query('u'))), 'face' => request()->query('face') === 'rear' ? 'rear' : 'front'];
            $this->form->fill([...$this->data, 'asset_type_id' => AssetType::whereNull('tenant_id')->where('key', 'server')->value('id'),
                'location_id' => $rack->location_id, 'room_id' => $rack->room_id, 'rack_units' => 1]);
        }

        $this->autofocus = $this->asset === null ? $this->focusField() : null;
    }

    public function form(Schema $schema): Schema
    {
        $canManageCatalog = auth()->user()->can('catalog.manage');
        $tenant = app(Tenancy::class)->tenant();
        $required = fn (string $field) => $tenant->assetFieldMode($field) === 'required';
        $shown = fn (string $field) => $tenant->showsAssetField($field);
        $organizationId = $this->asset?->organization_id ?? app(Tenancy::class)->organization()->getKey();

        return $schema
            ->statePath('data')
            ->components([
                // Everything visible, packed four across, so a quick add and a
                // full one are the same form. A tenant decides in Settings which
                // of these are required.
                Section::make()->compact()->columns(4)->schema([
                    Select::make('asset_type_id')->label('Type')->required()->live()
                        ->options(fn () => AssetType::offered($this->asset?->asset_type_id)->orderBy('sort')->orderBy('name')->pluck('name', 'public_id'))->publicIds(AssetType::class)
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state) {
                            $set('specs', []);
                            $this->typePicked = true;
                        })
                        ->createOptionForm($canManageCatalog ? [TextInput::make('name')->required()->maxLength(80)->rule(self::unique(AssetType::class, 'There is already one with that name.'))] : null)
                        ->createOptionUsing(fn (array $data) => app(TypesAndMakes::class)->create(auth()->user(), AssetType::class, $data['name'])->public_id),
                    Select::make('manufacturer_id')->autofocus(fn () => $this->autofocus === 'manufacturer_id')->visible($shown('manufacturer_id'))->label('Make')->searchable()->required($required('manufacturer_id'))->live()
                        ->afterStateUpdated(fn (Set $set) => $set('identifiers', []))
                        ->options(fn () => Manufacturer::offered($this->asset?->manufacturer_id)->orderBy('name')->pluck('name', 'public_id'))->publicIds(Manufacturer::class)
                        ->createOptionForm($canManageCatalog ? [TextInput::make('name')->required()->maxLength(80)->rule(self::unique(Manufacturer::class, 'There is already one with that name.'))] : null)
                        ->createOptionUsing(fn (array $data) => app(TypesAndMakes::class)->create(auth()->user(), Manufacturer::class, $data['name'])->public_id),
                    TextInput::make('model')->autofocus(fn () => $this->autofocus === 'model')->visible($shown('model'))->maxLength(255)->required($required('model'))->live(debounce: 400)
                        // Suggests catalog models for the make and type picked; anything may still be typed.
                        ->datalist(fn (Get $get) => $this->catalogEntry ? [] : $this->catalogMatches($get('manufacturer_id'), $get('model'), $get('asset_type_id'), 10)->pluck('model')->unique()->values()->all())
                        ->afterStateUpdated(fn (Get $get, ?string $state) => $this->modelTyped($get('manufacturer_id'), $state, $get('asset_type_id'))),
                    // A known device: offer its details from the catalog.
                    ViewComponent::make('livewire.assets.catalog-match')->columnSpanFull()
                        ->visible(fn (Get $get) => $this->catalogEntry !== null || $this->catalogMatches($get('manufacturer_id'), $get('model'), $get('asset_type_id'))->isNotEmpty())
                        ->viewData(fn (Get $get) => ['matches' => $this->catalogMatches($get('manufacturer_id'), $get('model'), $get('asset_type_id')), 'chosen' => $this->catalogEntry ? DeviceModel::visibleTo()->where('public_id', $this->catalogEntry)->first() : null]),
                    TextInput::make('serial_number')->visible($shown('serial_number'))
                        ->label(fn (Get $get) => MakeIdentifiers::serialLabel($this->makeKey($get('manufacturer_id'))))
                        ->live(onBlur: true)
                        ->helperText(fn (Get $get) => collect(MakeIdentifiers::derived($this->makeKey($get('manufacturer_id')), $get('serial_number')))
                            ->map(fn ($value, $label) => "{$label} {$value}")->join(', ') ?: null)->maxLength(255)->required($required('serial_number'))->autofocus(fn () => $this->autofocus === 'serial_number')
                        ->suffixAction(self::scanAction('scanSerial', 'serial_number', 'Scan the serial number'))
                        ->suffixAction($this->phoneScanAction('phoneSerial', 'serial_number')),
                    // The maker's own identifiers, shown for the make picked.
                    Group::make()->columnSpan(fn (Get $get) => max(1, count($this->identifierFields($get('manufacturer_id')))))
                        ->visible(fn (Get $get) => $this->identifierFields($get('manufacturer_id')) !== [])
                        ->columns(fn (Get $get) => max(1, count($this->identifierFields($get('manufacturer_id')))))
                        ->schema(fn (Get $get) => collect($this->identifierFields($get('manufacturer_id')))
                            ->map(fn (string $label, string $key) => TextInput::make("identifiers.{$key}")->label($label)->maxLength(60))
                            ->values()->all()),
                    TextInput::make('asset_tag')->autofocus(fn () => $this->autofocus === 'asset_tag')->visible($shown('asset_tag'))->label('Asset tag')->maxLength(100)
                        ->suffixAction(self::scanAction('scanTag', 'asset_tag', 'Scan the asset tag'))
                        ->suffixAction($this->phoneScanAction('phoneTag', 'asset_tag'))
                        // With a series picked, a blank tag means take the next one.
                        ->required(fn (Get $get) => $required('asset_tag') && ! ($this->asset === null && $get('asset_tag_series_id')))
                        ->placeholder(fn (Get $get) => $this->asset === null && $get('asset_tag_series_id') ? 'Next from series' : null)
                        ->helperText(fn () => $this->asset === null ? $this->yourTags() : null)
                        ->rule(fn () => Rule::unique('assets', 'asset_tag')->where('organization_id', $organizationId)->ignore($this->asset?->getKey())),
                    Select::make('asset_tag_series_id')->label('Tag series')->live()
                        ->visible(fn () => $shown('asset_tag') && $this->asset === null && AssetTagSeries::active()->numbered()->exists())
                        ->placeholder('None, type or scan the tag')
                        ->options(fn () => AssetTagSeries::active()->numbered()->orderBy('name')->get()
                            ->mapWithKeys(fn (AssetTagSeries $series) => [$series->public_id => "{$series->name} (next {$series->preview()})"]))
                        ->publicIds(AssetTagSeries::class)
                        ->dehydrated(false),
                    TextInput::make('name')->autofocus(fn () => $this->autofocus === 'name')->label('Name or hostname')->visible($shown('name'))->maxLength(255)->required($required('name')),
                    // Statuses a person sets by hand: the available one and the plain
                    // labels. Assigned and disposed come from their own actions.
                    Select::make('status_id')->autofocus(fn () => $this->autofocus === 'status_id')->label('Status')->required()->selectablePlaceholder(false)
                        ->options(fn () => self::activeOrCurrent(Status::where(fn ($q) => $q->whereNull('role')->orWhere('role', 'available'))
                            ->orderBy('sort')->orderBy('name'), $this->asset?->status_id))
                        ->publicIds(Status::class)
                        ->visible(fn () => $shown('status') && ($this->asset === null || ! in_array($this->asset->status, [AssetStatus::Assigned, AssetStatus::Disposed], true))),
                    Select::make('condition')->autofocus(fn () => $this->autofocus === 'condition')->visible($shown('condition'))->required($required('condition'))
                        ->options(collect(AssetCondition::cases())->mapWithKeys(fn (AssetCondition $c) => [$c->value => $c->label()])),
                    Select::make('location_id')->autofocus(fn () => $this->autofocus === 'location_id')->visible($shown('location_id'))->label('Location')->searchable()->required($required('location_id'))
                        ->options(fn () => self::activeOrCurrent(Location::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                            ->orderBy('name'), $this->asset?->location_id))
                        ->publicIds(Location::class)->live()
                        ->afterStateUpdated(fn (Set $set) => $set('room_id', null))
                        ->createOptionForm($canManageCatalog ? [TextInput::make('name')->required()->maxLength(120)] : null)
                        ->createOptionUsing(fn (array $data) => app(OrganizationLists::class)->named(auth()->user(), Location::class, $data['name'])->public_id),
                    TextInput::make('rack_units')->label('Rack height')->suffix('U')->integer()->minValue(1)->maxValue(20)->placeholder('1')
                        ->visible(fn (Get $get) => in_array($this->typeKey($get('asset_type_id')), SaveAsset::RACK_MOUNT, true))
                        ->helperText('For a switch, server or other rack mount equipment.'),
                    Select::make('rack_depth')->label('Depth')->options(['full' => 'Full depth', 'half' => 'Half depth'])->placeholder('Not recorded')
                        ->visible(fn (Get $get) => in_array($this->typeKey($get('asset_type_id')), SaveAsset::RACK_MOUNT, true)),
                    Select::make('room_id')->autofocus(fn () => $this->autofocus === 'room_id')->visible($shown('room'))->label('Room')->searchable()->required($required('room'))
                        ->options(fn (Get $get) => ($location = PublicIds::key(Location::class, $get('location_id')))
                            ? Room::withoutGlobalScope(OrganizationScope::class)->where('location_id', $location)->orderBy('name')->pluck('name', 'public_id')
                            : [])
                        ->publicIds(Room::class)
                        ->disabled(fn (Get $get) => blank($get('location_id')))
                        ->placeholder(fn (Get $get) => blank($get('location_id')) ? 'Choose a location first' : 'No room')
                        ->createOptionForm($canManageCatalog ? [
                            TextInput::make('name')->required()->maxLength(120)->placeholder('214, Server room, Front office'),
                            TextInput::make('floor')->maxLength(40),
                        ] : null)
                        ->createOptionUsing(function (array $data, Get $get) {
                            $location = Location::withoutGlobalScope(OrganizationScope::class)->where('public_id', $get('location_id'))->firstOrFail();

                            return app(Rooms::class)->addForEquipment(auth()->user(), $location, (string) $data['name'], $data['floor'] ?? null)->public_id;
                        }),
                    Select::make('department_id')->autofocus(fn () => $this->autofocus === 'department_id')->visible($shown('department_id'))->label('Department')->searchable()->required($required('department_id'))
                        ->options(fn () => self::activeOrCurrent(Department::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                            ->orderBy('name'), $this->asset?->department_id))
                        ->publicIds(Department::class)
                        ->createOptionForm($canManageCatalog ? [TextInput::make('name')->required()->maxLength(120)] : null)
                        ->createOptionUsing(fn (array $data) => app(OrganizationLists::class)->named(auth()->user(), Department::class, $data['name'])->public_id)
                        ->helperText('For shared equipment such as a copier. Assigned equipment shows its holder\'s department.'),
                    Toggle::make('is_loaner')->label('Loaner')->inline(false)
                        ->helperText('Kept ready to lend out for a few days.'),
                    DatePicker::make('purchased_at')->autofocus(fn () => $this->autofocus === 'purchased_at')->live(onBlur: true)->disabled(fn (Get $get) => filled($get('warranty_contract_id')))->visible($shown('purchased_at'))->label('Purchased')->required($required('purchased_at')),
                    DatePicker::make('end_of_life_on')->label('End of life')->live(onBlur: true)
                        ->helperText(function (Get $get) {
                            $computed = app(Lifecycle::class)->computed(PublicIds::key(AssetType::class, $get('asset_type_id')), $get('purchased_at'));

                            return match (true) {
                                filled($get('end_of_life_on')) => 'Set for this item. Clear it to use the type\'s lifetime.',
                                $computed !== null => $computed->format('M j, Y').', from the purchase date and the type\'s lifetime. Set a date to override it.',
                                default => 'Set a date, or a purchase date for a type with a lifetime in Settings, Lifecycle.',
                            };
                        }),
                    TextInput::make('purchase_price')->autofocus(fn () => $this->autofocus === 'purchase_price')->visible($shown('purchase_price'))->label('Price')->numeric()->minValue(0)->prefix('$')->required($required('purchase_price')),
                    Select::make('vendor_id')->autofocus(fn () => $this->autofocus === 'vendor_id')->visible($shown('vendor_id'))->label('Vendor')->searchable()->required($required('vendor_id'))
                        ->options(fn () => self::activeOrCurrent(Vendor::orderBy('name'), $this->asset?->vendor_id))->publicIds(Vendor::class)
                        ->createOptionForm($canManageCatalog ? [TextInput::make('name')->required()->maxLength(120)->rule(self::unique(Vendor::class, 'There is already a vendor with that name.'))] : null)
                        ->createOptionUsing(fn (array $data) => app(Vendors::class)->save(auth()->user(), null, ['name' => $data['name']])->public_id),
                    Select::make('warranty_contract_id')->autofocus(fn () => $this->autofocus === 'warranty_contract_id')->visible($shown('warranty_contract_id'))->label('Warranty contract')->searchable()->live()
                        ->required($required('warranty_contract_id'))
                        ->options(fn () => WarrantyContract::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                            ->orderByDesc('purchased_at')->get()->mapWithKeys(fn (WarrantyContract $c) => [$c->public_id => $c->name.($c->ends_at ? ', ends '.$c->ends_at->toFormattedDateString() : '')]))
                        ->publicIds(WarrantyContract::class)
                        ->createOptionForm(auth()->user()->can('assets.update') ? WarrantyContractIndex::fields() : null)
                        ->createOptionModalHeading('Add warranty contract')
                        ->createOptionUsing(fn (array $data) => app(WarrantyContracts::class)->save(auth()->user(), null, $data)->public_id)
                        ->afterStateUpdated(function (Set $set, $state) {
                            if ($state && ($contract = WarrantyContract::withoutGlobalScope(OrganizationScope::class)->with('vendor')->where('public_id', $state)->first())) {
                                $set('purchased_at', $contract->purchased_at?->toDateString());
                                $set('order_number', $contract->order_number);
                                $set('warranty_expires_at', $contract->ends_at?->toDateString());
                                $set('vendor_id', $contract->vendor?->public_id);
                            }
                        })
                        ->helperText(fn (Get $get) => $get('warranty_contract_id') ? 'Purchase date, order number and warranty end come from the contract.' : null),
                    TextInput::make('order_number')->autofocus(fn () => $this->autofocus === 'order_number')->disabled(fn (Get $get) => filled($get('warranty_contract_id')))->visible($shown('order_number'))->label('Order number')->maxLength(255)->required($required('order_number')),
                    DatePicker::make('warranty_expires_at')->autofocus(fn () => $this->autofocus === 'warranty_expires_at')->disabled(fn (Get $get) => filled($get('warranty_contract_id')))->visible($shown('warranty_expires_at'))->label('Warranty expires')->required($required('warranty_expires_at')),
                ]),

                Section::make('Details')->compact()->columns(4)
                    ->visible(fn (Get $get) => $this->specFields($get('asset_type_id')) !== [])
                    ->schema(fn (Get $get) => collect($this->specFields($get('asset_type_id')))
                        ->map(fn (string $label, string $key) => match (true) {
                            in_array($key, TypeSpecs::URLS, true) => TextInput::make("specs.{$key}")->label($label)->maxLength(255)->url()->placeholder('https://10.0.0.20')->columnSpan(2),
                            isset(TypeSpecs::CHOICES[$key]) => Select::make("specs.{$key}")->label($label)->options(TypeSpecs::CHOICES[$key])->in(array_keys(TypeSpecs::CHOICES[$key]))->live(condition: $key === 'hypervisor'),
                            in_array($key, TypeSpecs::BOOLEANS, true) => Toggle::make("specs.{$key}")->label($label)->inline(false),
                            isset(TypeSpecs::NUMBERS[$key]) => TextInput::make("specs.{$key}")->label($label)->numeric()->minValue(TypeSpecs::NUMBERS[$key][0])->maxValue(TypeSpecs::NUMBERS[$key][1]),
                            default => TextInput::make("specs.{$key}")->label($label)->maxLength(255),
                        })
                        ->values()
                        // A host's cluster: for a server or storage with a hypervisor.
                        ->push(Select::make('cluster_id')->label('Cluster')->placeholder('None, a standalone host')
                            ->visible(fn (Get $get) => in_array($this->typeKey($get('asset_type_id')), TypeSpecs::HOST_TYPES, true) && filled($get('specs.hypervisor')))
                            ->options(fn () => self::activeOrCurrent(Cluster::orderBy('name'), $this->asset?->cluster_id))
                            ->publicIds(Cluster::class)->columnSpan(2))
                        ->all()),

                Section::make('MAC addresses')->compact()->schema([
                    Repeater::make('mac_addresses')->hiddenLabel()->defaultItems(0)->reorderable(false)->columns(self::portOptions($this->asset) === [] ? 2 : 3)->addActionLabel('Add MAC address')
                        ->schema([
                            Hidden::make('id'),
                            ...self::macAddressFields($this->asset, $organizationId),
                        ]),
                ]),

                Section::make('Custom fields')->compact()->columns(4)
                    ->visible(fn (Get $get) => $this->customFields($get('asset_type_id'))->isNotEmpty())
                    ->schema(fn (Get $get) => $this->customFields($get('asset_type_id'))
                        ->map(fn (AssetField $field) => CustomValues::component($field))->all()),

                Textarea::make('notes')->autofocus(fn () => $this->autofocus === 'notes')->visible($shown('notes'))->rows(2),
            ]);
    }

    /**
     * A MAC address, its label and, on equipment with ports, its port, as the form and the equipment page edit them.
     * The address is formatted on blur.
     *
     * @return list<TextInput|Select>
     */
    public static function macAddressFields(?Asset $asset, int $organizationId): array
    {
        return [
            TextInput::make('address')->label('MAC address')->required()->placeholder('AA:BB:CC:DD:EE:FF')->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('address', MacAddress::normalize($state) ?? $state))
                ->helperText(fn (?string $state) => self::macHolder($asset, $state, $organizationId)),
            TextInput::make('label')->maxLength(60)->placeholder('Wi-Fi, Ethernet, iDRAC'),
            Select::make('port')->label('Port')->placeholder('None')->options(fn () => self::portOptions($asset))
                ->visible(fn () => self::portOptions($asset) !== []),
        ];
    }

    /**
     * The equipment's own ports, by number, described or not.
     *
     * @return array<int, string>
     */
    private static function portOptions(?Asset $asset): array
    {
        if ($asset === null) {
            return [];
        }
        $names = $asset->ports()->pluck('name', 'number');
        $count = max((int) $asset->port_count, (int) $names->keys()->max());

        return $count < 1 ? [] : collect(range(1, $count))->mapWithKeys(fn (int $n) => [$n => Port::numbered($n, $names->get($n))])->all();
    }

    /**
     * Under every MAC address: a status region, so screen readers announce the note when it appears, holding a link to
     * other equipment of the client that has the address.
     */
    private static function macHolder(?Asset $asset, ?string $address, int $organizationId): HtmlString
    {
        $digits = MacAddress::digits($address);
        $holder = $digits === null ? null : app(SaveAsset::class)->holder($asset, $organizationId, $digits);
        $note = $holder === null ? '' : 'Already on <a class="underline" href="'.e(route('assets.show', $holder)).'">'.e($holder->networkName()).'</a>.';

        return new HtmlString('<span role="status">'.$note.'</span>');
    }

    /** @return Collection<int, AssetField> */
    private function customFields(mixed $typeId): Collection
    {
        return AssetField::active()->forType(PublicIds::key(AssetType::class, $typeId))->orderBy('sort')->orderBy('label')->get();
    }

    private function makeKey(mixed $manufacturerId): ?string
    {
        return $manufacturerId ? Manufacturer::where('public_id', $manufacturerId)->value('key') : null;
    }

    /** @return array<string, string> */
    private function identifierFields(mixed $manufacturerId): array
    {
        return MakeIdentifiers::fields($this->makeKey($manufacturerId));
    }

    /** The pre-printed tags handed to the person adding equipment, and how many are left. */
    private function yourTags(): ?string
    {
        $ranges = AssetTagRange::where('user_id', auth()->id())->with('series')->get()
            ->filter(fn (AssetTagRange $range) => $range->series && $range->series->archived_at === null && $range->left() > 0);
        $batches = AssetTagSeries::active()->where('kind', AssetTagSeries::PREPRINTED)->where('default_for_user_id', auth()->id())->get()
            ->filter(fn (AssetTagSeries $series) => ! $series->isUsedUp());

        $lines = [
            ...$ranges->map(fn (AssetTagRange $r) => "{$r->label()}, {$r->left()} left"),
            ...$batches->map(fn (AssetTagSeries $s) => "{$s->name}: {$s->left()} left".($s->isRunningLow() ? ', running low' : '')),
        ];

        return $lines === [] ? null : 'Your tags: '.implode('; ', $lines).'.';
    }

    /** @return array<string, string> */
    private function specFields(mixed $typeId): array
    {
        return $typeId ? TypeSpecs::for(AssetType::where('public_id', $typeId)->value('key')) : [];
    }

    /** Built in types that are usually rack mount, so the form asks their height and depth. */
    private function typeKey(mixed $typeId): ?string
    {
        return $typeId ? AssetType::where('public_id', $typeId)->value('key') : null;
    }

    /** What the form edits; nothing else of the asset, such as its keys, goes into the page. */
    private const FIELDS = [
        'asset_type_id', 'manufacturer_id', 'model', 'serial_number', 'asset_tag', 'name', 'status_id', 'condition', 'location_id', 'room_id', 'cluster_id', 'rack_units', 'rack_depth', 'department_id',
        'is_loaner', 'purchased_at', 'end_of_life_on', 'purchase_price', 'vendor_id', 'warranty_contract_id', 'order_number', 'warranty_expires_at', 'notes',
    ];

    /** Form fields named apart from the setting that shows them. */
    private const FORM_FIELDS = ['status' => 'status_id', 'room' => 'room_id'];

    /** Fields that repeat across a batch of the same equipment. */
    private const KEPT_FOR_NEXT = [
        'asset_type_id', 'manufacturer_id', 'model', 'specs', 'identifiers', 'custom', 'status_id', 'condition', 'location_id', 'department_id', 'is_loaner',
        'purchased_at', 'purchase_price', 'vendor_id', 'warranty_contract_id', 'order_number', 'warranty_expires_at', 'asset_tag_series_id',
    ];

    /**
     * Catalog entries for what is typed, not counting ones dismissed or already chosen.
     *
     * @return Collection<int, DeviceModel>
     */
    private function catalogMatches(?string $makeId, ?string $model, ?string $typeId = null, int $limit = 3): Collection
    {
        if ($this->catalogEntry !== null || blank($model)) {
            return collect();
        }
        $make = filled($makeId) ? Manufacturer::where('public_id', $makeId)->value('name') : null;

        return app(ModelMatch::class)->match($make, $model, $limit + count($this->catalogDismissed), $this->typePicked ? $this->typeKey($typeId) : null)
            ->reject(fn (DeviceModel $d) => in_array($d->public_id, $this->catalogDismissed, true))->take($limit)->values();
    }

    /**
     * As the model is typed: a model picked from the suggestions, or typed exactly, fills everything from the catalog;
     * typing away from a chosen entry's model unties it.
     */
    private function modelTyped(?string $makeId, ?string $model, ?string $typeId): void
    {
        if ($this->catalogEntry !== null) {
            $chosen = DeviceModel::visibleTo()->where('public_id', $this->catalogEntry)->value('model');
            if (ModelMatch::key((string) $model) !== ModelMatch::key((string) $chosen)) {
                $this->catalogEntry = null;
            }

            return;
        }
        $make = filled($makeId) ? Manufacturer::where('public_id', $makeId)->value('name') : null;
        $exact = app(ModelMatch::class)->exact($make, $model, $this->typePicked ? $this->typeKey($typeId) : null);
        if ($exact && ! in_array($exact->public_id, $this->catalogDismissed, true)) {
            $this->useCatalogEntry($exact->public_id);
        }
    }

    /** "Use these details": type, make, model and rack size from the catalog; ports are laid out when it is saved. */
    public function useCatalogEntry(string $publicId): void
    {
        $entry = DeviceModel::visibleTo()->where('public_id', $publicId)->firstOrFail();
        $make = Manufacturer::offered()->get()->first(fn (Manufacturer $m) => ModelMatch::key($m->name) === ModelMatch::key($entry->make))
            ?? (auth()->user()->can('catalog.manage') ? $this->addMake($entry->make) : null);
        $type = $entry->type_key ? AssetType::whereNull('tenant_id')->where('key', $entry->type_key)->value('public_id') : null;

        $this->data = [
            ...$this->data,
            'model' => $entry->model,
            ...($make ? ['manufacturer_id' => $make->public_id] : []),
            ...($type ? ['asset_type_id' => $type] : []),
            ...($entry->u_height > 0 ? ['rack_units' => (int) ceil($entry->u_height)] : []),
            ...($entry->full_depth !== null ? ['rack_depth' => $entry->full_depth ? 'full' : 'half'] : []),
            // The model's own details (a camera's shape, power, lenses); this unit's address and the like stay as typed.
            'specs' => [...($this->data['specs'] ?? []), ...array_intersect_key($entry->specs ?? [], array_flip(TypeSpecs::MODEL_LEVEL))],
        ];
        $this->catalogEntry = $entry->public_id;
    }

    public function dismissCatalogEntry(string $publicId): void
    {
        $this->catalogDismissed[] = $publicId;
    }

    /** Back to typing freely; the equipment is no longer tied to the catalog entry. */
    public function clearCatalogEntry(): void
    {
        $this->catalogDismissed[] = (string) $this->catalogEntry;
        $this->catalogEntry = null;
    }

    /** How many were added in this run of Save and add another. */
    public int $addedInARow = 0;

    public function save()
    {
        $asset = $this->store();

        if ($this->placeIn && ($rack = Rack::where('public_id', $this->placeIn['rack'])->first())) {
            $units = max(1, (int) $asset->rack_units);
            try {
                // The walkthrough names the top U of the slot; equipment is stored by its bottom U.
                $warning = app(RackPlacement::class)->place(auth()->user(), $asset, $rack, max(1, $this->placeIn['u'] - $units + 1), $units, $asset->rack_depth, $this->placeIn['face']);
                Notification::make()->title('Saved and placed at '.$asset->fresh()->rackPosition())->body($warning)->success()->send();
            } catch (ValidationException|AuthorizationException|Conflict $e) {
                $why = $e instanceof ValidationException ? ($e->errors()['rack_u'][0] ?? $e->getMessage()) : $e->getMessage();
                Notification::make()->title('Saved, not placed')->body($why.' Place it from the rack page.')->warning()->send();
            }

            return redirect()->route('network.racks.walkthrough', ['rack' => $rack, 'u' => $this->placeIn['u'], 'face' => $this->placeIn['face']]);
        }

        Notification::make()->title('Saved')->success()->send();

        return redirect()->route('assets.show', $asset);
    }

    /**
     * Save, then start the next one with the batch fields kept and the cursor
     * back in the company's default field, ready for the scanner.
     */
    public function saveAndAddAnother(): void
    {
        abort_if($this->asset !== null, 404);

        $asset = $this->store();
        $kept = array_intersect_key($this->data, array_flip(self::KEPT_FOR_NEXT));
        $this->addedInARow++;

        $this->form->fill($kept);   // the catalog entry is kept too: the next one is usually the same device

        Notification::make()
            ->title('Saved '.($asset->asset_tag ?: $asset->serial_number ?: 'equipment'))
            ->body("{$this->addedInARow} added. Ready for the next one.")
            ->success()->send();

        if ($field = $this->form->getFlatFields()[$this->focusField()] ?? null) {
            $this->js('document.getElementById('.Js::from($field->getId()).')?.focus()');
        }
    }

    /**
     * The form field that gets the cursor: the company's default field, or while that one is switched off, Serial
     * number, else the first field that shows and can be typed in. Null when there is none.
     */
    private function focusField(): ?string
    {
        $fields = $this->form->getFlatFields();
        $setting = app(Tenancy::class)->tenant()->defaultAssetField();
        $candidates = array_map(fn (string $f) => self::FORM_FIELDS[$f] ?? $f,
            [...($setting === null ? [] : [$setting]), 'serial_number', ...array_keys(Tenant::CONFIGURABLE_ASSET_FIELDS)]);

        foreach ($candidates as $name) {
            if (isset($fields[$name]) && ! $fields[$name]->isDisabled()) {
                return $name;
            }
        }

        return null;
    }

    private function store(): Asset
    {
        $seriesId = $this->data['asset_tag_series_id'] ?? null;
        $data = $this->form->getState();

        try {
            return $this->persist($data, $seriesId);
        } catch (ValidationException $e) {
            // Raised while saving (a used up series, a tag outside its range): put it on the form field it belongs to.
            // A MAC address row is named by its place in the list, and its field by the row's key.
            $rows = array_keys($this->data['mac_addresses'] ?? []);
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => [
                'data.'.preg_replace_callback('/^mac_addresses\.(\d+)\./', fn ($n) => 'mac_addresses.'.($rows[(int) $n[1]] ?? $n[1]).'.', $k) => $m,
            ])->all());
        }
    }

    /** @param  array<string, mixed>  $data */
    private function persist(array $data, mixed $seriesId): Asset
    {
        $series = $this->asset === null && $seriesId ? AssetTagSeries::active()->where('public_id', $seriesId)->first() : null;
        $entry = $this->catalogEntry ? DeviceModel::where('public_id', $this->catalogEntry)->first() : null;
        $employee = $this->asset === null ? $this->assignee($this->forEmployee) : null;

        $asset = app(SaveAsset::class)(auth()->user(), $this->asset, $data, $series, $entry,
            $employee && auth()->user()->can('assets.assign') ? $employee : null);

        $this->warnAboutDuplicateSerial($asset);

        return $asset;
    }

    /** A current employee at this client, by public id. */
    private function assignee(?string $publicId): ?Employee
    {
        return filled($publicId) ? Employee::current()->where('public_id', $publicId)->first() : null;
    }

    /** Duplicate serials are allowed (an asset added again), but worth a look. */
    private function warnAboutDuplicateSerial(Asset $asset): void
    {
        if (blank($asset->serial_number)) {
            return;
        }

        $others = Asset::withoutGlobalScope(OrganizationScope::class)
            ->where('serial_number', $asset->serial_number)->whereKeyNot($asset->getKey())->count();

        if ($others > 0) {
            Notification::make()->warning()->persistent()
                ->title("Serial {$asset->serial_number} is also on {$others} other ".str('asset')->plural($others))
                ->send();
        }
    }

    public function render(): View
    {
        return view('livewire.assets.form')->title($this->asset ? 'Edit equipment' : 'Add equipment');
    }

    /** A make from the device library the company does not have yet. An archived one of that name stays archived. */
    private function addMake(string $name): ?Manufacturer
    {
        try {
            return app(TypesAndMakes::class)->create(auth()->user(), Manufacturer::class, $name);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * Options for a select over an archivable list: the active entries, and the equipment's current entry even when
     * archived, marked so, so the saved value keeps its name.
     *
     * @param  Builder<Model>  $query
     * @return array<string, string>
     */
    private static function activeOrCurrent(Builder $query, ?int $current): array
    {
        return $query->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('archived_at'))->when($current, fn (Builder $q) => $q->orWhere($q->qualifyColumn('id'), $current)))
            ->get()->mapWithKeys(fn (Model $entry) => [$entry->public_id => $entry->name.($entry->archived_at ? ' (archived)' : '')])->all();
    }

    /** The "add one" forms refuse a name already on the list, as the list's own page does. */
    private static function unique(string $model, string $message): \Closure
    {
        return fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! $model::where('name', trim((string) $value))->exists() || $fail($message);
    }

    /**
     * On a computer, the phone scans instead: a QR code opens the scanner on the phone and the value lands in the
     * field. A computer's own camera is never used; phones and tablets have the Scan button.
     */
    private function phoneScanAction(string $name, string $field): Action
    {
        return $this->handOffAction($name, PhoneHandOff::SCAN, $this->asset, $field)
            ->icon('heroicon-m-device-phone-mobile')->iconButton()->tooltip('Use your phone')
            ->extraAttributes(['class' => 'camera:hidden']);
    }

    /** A value scanned on the phone fills its field. */
    protected function handOffScanned(string $field, string $value): void
    {
        if (in_array($field, ['asset_tag', 'serial_number'], true)) {
            data_set($this->data, $field, $value);
        }
    }

    /**
     * A camera button on phones that reads a barcode into the field, like a handheld scanner.
     * It runs in the browser; nothing goes to the server until the form is saved.
     */
    private static function scanAction(string $name, string $field, string $title): Action
    {
        return Action::make($name)->label('Scan')->icon('heroicon-m-camera')->iconButton()
            ->extraAttributes(['class' => 'hidden camera:inline-flex'])
            ->alpineClickHandler("tekScanStart({ title: '{$title}' }).then(v => { if (v) \$wire.set('data.{$field}', v) })");
    }
}
