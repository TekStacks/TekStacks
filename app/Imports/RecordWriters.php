<?php

namespace App\Imports;

use App\Actions\Users\InviteUser;
use App\Assets\Custody;
use App\Assets\CustomFields;
use App\Assets\DeleteAsset;
use App\Assets\DisposalMethod;
use App\Assets\DisposeAsset;
use App\Assets\FieldKind;
use App\Assets\SaveAsset;
use App\Assets\TagSeries;
use App\Assets\WarrantyContracts;
use App\Auth\Actor;
use App\Catalog\OrganizationLists;
use App\Catalog\OwnDeviceModels;
use App\Catalog\Statuses;
use App\Catalog\TypesAndMakes;
use App\Catalog\Vendors;
use App\Changes\SaveChange;
use App\Checklists\Checklists;
use App\Checklists\ChecklistTemplates;
use App\Docs\Attachments;
use App\Docs\FoldersToSpaces;
use App\Docs\SavePage;
use App\Docs\Spaces;
use App\Files\FileName;
use App\Files\RecordFiles;
use App\Files\RecordPhotos;
use App\Files\SaveFile;
use App\Labels\LabelTemplates;
use App\Licenses\Licenses;
use App\Licenses\Seats;
use App\Links\Links;
use App\Locations\LocationImage;
use App\Lookups\Lookups;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetMacAddress;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Change;
use App\Models\ChangeFile;
use App\Models\ChangeTarget;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\Connection;
use App\Models\Contact;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\DocPage;
use App\Models\DocSpace;
use App\Models\Employee;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\IpAddress;
use App\Models\IpRange;
use App\Models\LabelTemplate;
use App\Models\Lag;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Link;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\Port;
use App\Models\PowerCircuit;
use App\Models\PowerFeed;
use App\Models\PrivateNetwork;
use App\Models\PublishedService;
use App\Models\Rack;
use App\Models\RackItem;
use App\Models\Room;
use App\Models\Service;
use App\Models\Software;
use App\Models\Status;
use App\Models\Subnet;
use App\Models\Task;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use App\Network\Cables;
use App\Network\CircuitMaps;
use App\Network\Circuits;
use App\Network\Ports;
use App\Network\Power;
use App\Network\PrivateNetworks;
use App\Network\PublishedServices;
use App\Network\RackPlacement;
use App\Network\Racks;
use App\Network\Rooms;
use App\Network\Subnets;
use App\Network\Vlans;
use App\People\Contacts;
use App\People\Employees;
use App\Services\Services;
use App\Tasks\Tasks;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Virtualization\Clusters;
use App\Virtualization\VirtualMachines;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordWriters
{
    /** @var array<string, class-string<Model>> */
    public const MODELS = [
        'accessories' => Accessory::class, 'assets' => Asset::class, 'asset_mac_addresses' => AssetMacAddress::class, 'asset_fields' => AssetField::class, 'asset_statuses' => Status::class,
        'asset_tag_series' => AssetTagSeries::class, 'asset_types' => AssetType::class, 'changes' => Change::class, 'checklists' => Checklist::class,
        'checklist_items' => ChecklistItem::class, 'checklist_templates' => ChecklistTemplate::class, 'circuits' => Circuit::class, 'clusters' => Cluster::class,
        'connections' => Connection::class, 'contacts' => Contact::class, 'departments' => Department::class, 'device_models' => DeviceModel::class,
        'doc_pages' => DocPage::class, 'doc_spaces' => DocSpace::class, 'employees' => Employee::class, 'files' => File::class,
        'file_versions' => FileVersion::class, 'ip_addresses' => IpAddress::class, 'ip_ranges' => IpRange::class, 'label_templates' => LabelTemplate::class,
        'lags' => Lag::class, 'licenses' => License::class, 'license_seats' => LicenseSeat::class, 'links' => Link::class, 'locations' => Location::class,
        'manufacturers' => Manufacturer::class, 'organizations' => Organization::class, 'ports' => Port::class, 'power_circuits' => PowerCircuit::class,
        'power_feeds' => PowerFeed::class, 'private_networks' => PrivateNetwork::class, 'published_services' => PublishedService::class, 'racks' => Rack::class, 'rack_items' => RackItem::class,
        'rooms' => Room::class, 'services' => Service::class, 'software' => Software::class, 'subnets' => Subnet::class, 'tasks' => Task::class,
        'users' => User::class, 'vendors' => Vendor::class, 'vendor_contacts' => VendorContact::class, 'virtual_machines' => VirtualMachine::class,
        'vlans' => Vlan::class, 'warranty_contracts' => WarrantyContract::class,
    ];

    /** @var list<class-string<Model>> records that take files of any type; a file linked to any other record is its photo */
    private const WITH_FILES = [Circuit::class];

    private const VIEWER = 'Viewer';

    private const NO_CONTENT = 'The export zip does not hold this file\'s content, so it is not imported. Export again with the files included.';

    /** @var array<string, string> a custom field's key in the file, and the key the new company gave it */
    private array $fieldKeys = [];

    /** @var array<string, true> the keys, in the new company, of the Employee fields the file gave */
    private array $employeeFields = [];

    /** The key of the Employee field an earlier version's branch managers go in, once a location is written with one. */
    private ?string $managerField = null;

    private bool $organizationTaken = false;

    /** @var array<string, array{name: string, description: ?string}> snippets waiting for their first version, by the file's id */
    private array $snippets = [];

    private ?ArchiveFiles $files = null;

    /** @var array<string, true> */
    private array $photos = [];

    /** @var list<array{0: Location, 1: string, 2: ?string, 3: ?string}> each written location, the public id of the file its image was, and its focus point */
    private array $locationImages = [];

    /** @var array<string, array<string, list<string>>> each VLAN's and subnet's locations, by the file's public ids */
    private array $placed = [];

    /** @var array<string, DocPage> the home page each written space was made with, by the public id the file gives it */
    private array $homePages = [];

    /** @var array<int, DocSpace> written spaces that are archived in the file, by key */
    private array $archivedSpaces = [];

    /** Whether the file is from before documentation spaces, so its folders become them. */
    private bool $foldersBecomeSpaces = false;

    /** @var list<object{id: int, parent_id: ?int, organization_id: int, name: string, updated_at: Carbon}> the file's folders, which no table holds */
    private array $folders = [];

    /** @var array<int, int> the folder the file has each written page in, by page key */
    private array $folderOf = [];

    /** The person behind the writes, for what records a user by name; null when a company API token or the system writes. */
    private readonly ?User $person;

    /** @param  ?Actor  $admin  who the write classes act for: the person importing, or a company API token applying an incoming update */
    public function __construct(private readonly ?Actor $admin, private readonly ImportLinks $links, private readonly ImportReport $report)
    {
        $this->person = $admin instanceof User ? $admin : null;
    }

    /** Reads custom field values by this company's own field keys, as every source but a company export names them. */
    public function withOwnFieldKeys(): self
    {
        $keys = AssetField::query()->pluck('key')->all();
        $this->fieldKeys = array_combine($keys, $keys);

        return $this;
    }

    /** @param  array<string, true>  $photos  the files a record links to as its photo, by public id */
    public function readFilesFrom(ArchiveFiles $files, array $photos = []): void
    {
        $this->files = $files;
        $this->photos = $photos;
    }

    /**
     * Each VLAN's and subnet's locations, read from their link tables before the records are written, so a record is
     * checked for clashes where it will be rather than at every location.
     *
     * @param  array<string, array<string, list<string>>>  $placed  table => the record's public id => location public ids
     */
    public function placeFrom(array $placed): void
    {
        $this->placed = $placed;
    }

    /**
     * The locations this import wrote for a record the file placed. A record whose every location was left out is left
     * out too, rather than put at every location.
     *
     * @return array{location_ids?: list<int>}
     */
    private function placedAt(string $table, string $publicId): array
    {
        $named = $this->placed[$table][$publicId] ?? [];
        if ($named === []) {
            return [];
        }
        $ids = array_values(array_filter(array_map(fn (string $location) => $this->links->id('locations', $location), $named)));

        return $ids === [] ? throw new RowLeftOut('None of its locations is imported.') : ['location_ids' => $ids];
    }

    /** For a file with no documentation spaces: its pages are written in none, until finishSpaces() makes spaces of its folders. */
    public function makeSpacesOfFolders(): void
    {
        $this->foldersBecomeSpaces = true;
    }

    /**
     * Once every page is written: archives the spaces the file has as archived, so each page archived with one is
     * restored with it, or makes the spaces of a file that has none.
     */
    public function finishSpaces(): void
    {
        if ($this->foldersBecomeSpaces) {
            app(FoldersToSpaces::class)(collect($this->folders)->sortBy(fn (object $folder) => Str::lower(Str::ascii($folder->name)))->values(), $this->folderOf);
        }
        foreach ($this->archivedSpaces as $space) {
            app(Spaces::class)->archive($this->admin, $space);
        }
    }

    /** Whether a record of the polymorphic type takes files of any type, rather than photos. */
    public static function takesAnyFile(string $type): bool
    {
        return in_array(Relation::getMorphedModel($type) ?? $type, self::WITH_FILES, true);
    }

    /** @param  Closure(UploadedFile): Model  $store */
    private function stored(string $table, string $publicId, string $name, Closure $store): Model
    {
        $upload = $publicId === '' ? null : $this->files?->upload($publicId, $name);
        if ($upload === null) {
            $this->links->leaveOut($table, $publicId, self::NO_CONTENT);

            throw new RowLeftOut(self::NO_CONTENT);
        }

        try {
            return $store($upload);
        } catch (ValidationException $e) {
            $reason = $name.' was refused: '.(collect($e->errors())->flatten()->first() ?? 'it is not a file TekStacks accepts.');
            $this->links->leaveOut($table, $publicId, $reason);

            throw new CellRefused($reason);
        }
    }

    /**
     * raw columns reach the writer as the file has them, so use them only to look up a record this import wrote. A
     * table naming a parents column gets each row after the row it names there. `add` and
     * `change` write an applied incoming update's values to a new and an existing record in place of `write` and
     * `update`, `restore` puts back the values an undone import changed, and `delete` removes a record it created.
     *
     * @return array{columns: list<string>, write: Closure(array<string, mixed>, string): ?Model, update?: Closure(Model, array<string, mixed>): void, add?: Closure(array<string, mixed>, string): Model, change?: Closure(Model, array<string, mixed>): mixed, restore?: Closure(Model, array<string, mixed>): mixed, delete?: Closure(Model): void, after?: list<string>, raw?: list<string>, parents?: string}|null
     */
    public function for(string $table): ?array
    {
        $method = 'write'.str_replace('_', '', ucwords($table, '_'));

        return method_exists($this, $method) ? $this->{$method}() : null;
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private static function find(string $class, mixed $id): ?Model
    {
        return $id === null ? null : $class::withoutGlobalScope(OrganizationScope::class)->find($id);
    }

    /** @param  list<string>  $columns */
    private static function pick(array $v, array $columns): array
    {
        return Arr::only($v, $columns);
    }

    private static function json(array $v, string $column): ?array
    {
        return ImportText::json($v[$column] ?? null, $column);
    }

    private function custom(array $v): ?array
    {
        $values = self::json($v, 'custom');
        if ($values === null) {
            return null;
        }
        $mapped = [];
        foreach ($values as $key => $value) {
            if (isset($this->fieldKeys[$key])) {
                $mapped[$this->fieldKeys[$key]] = $value;
            }
        }

        return $this->linkEmployees($mapped) ?: null;
    }

    /**
     * The values with each Employee field naming the employee this import wrote for the one the file names. A value that
     * names nobody in the file is left out and reported.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function linkEmployees(array $values): array
    {
        foreach (array_intersect_key($values, $this->employeeFields) as $key => $value) {
            $values[$key] = $this->publicIdOf('employees', is_string($value) ? $this->links->id('employees', $value) : null);
            if ($values[$key] === null) {
                unset($values[$key]);
                $this->report->empty('locations', 'custom');
            }
        }

        return $values;
    }

    private function publicIdOf(string $table, ?int $id): ?string
    {
        return $id === null ? null : DB::table($table)->where('id', $id)->value('public_id');
    }

    private function writeOrganizations(): array
    {
        // The first organization is the company's own, made when it was staged; any other is an MSP's client.
        return ['columns' => [], 'write' => function () {
            if (! $this->organizationTaken) {
                $this->organizationTaken = true;

                return app(Tenancy::class)->tenant()->defaultOrganization();
            }

            throw new RowLeftOut('An MSP\'s clients are add-on data, which needs that add-on\'s own import, so only your own company comes in.');
        }];
    }

    /**
     * Whether a users row is a person deactivated in the exported company, who is never imported.
     *
     * @param  array<string, string>  $row  the row's cells as the file holds them
     *
     * @api
     */
    public static function isDeactivatedUser(array $row): bool
    {
        return ($row['deactivated_at'] ?? '') !== '';
    }

    private function writeUsers(): array
    {
        return ['columns' => ['name', 'email', 'deactivated_at'], 'raw' => ['deactivated_at'], 'write' => function (array $v) {
            if (self::isDeactivatedUser($v)) {
                throw new RowLeftOut('A person deactivated in the exported company is not imported.');
            }

            return strtolower(trim((string) ($v['email'] ?? ''))) === $this->person?->email
                ? $this->person
                : app(InviteUser::class)($this->person, (string) ($v['name'] ?? ''), (string) ($v['email'] ?? ''), self::VIEWER, notify: false);
        }];
    }

    private function writeAssetTypes(): array
    {
        return $this->typeOrMake(AssetType::class);
    }

    private function writeManufacturers(): array
    {
        return $this->typeOrMake(Manufacturer::class);
    }

    /** @param  class-string<AssetType|Manufacturer>  $model */
    private function typeOrMake(string $model): array
    {
        return ['columns' => ['key', 'name', 'archived_at'], 'delete' => fn (AssetType|Manufacturer $entry) => app(TypesAndMakes::class)->delete($this->admin, $entry),
            'write' => function (array $v) use ($model) {
                // A built in row of the exporting install is this install's built in row with the same key or name.
                $builtIn = $model::query()->whereNull('tenant_id')->where(fn ($q) => filled($v['key'] ?? null)
                    ? $q->where('key', $v['key']) : $q->where('name', trim((string) ($v['name'] ?? ''))))->first();
                if ($builtIn !== null) {
                    return $builtIn;
                }
                $entry = app(TypesAndMakes::class)->create($this->admin, $model, (string) ($v['name'] ?? ''));
                if (filled($v['archived_at'] ?? null)) {
                    app(TypesAndMakes::class)->archive($this->admin, $entry);
                }

                return $entry;
            }];
    }

    private function writeAssetStatuses(): array
    {
        // The new company already has a status for each role the code acts on, so a row with a role updates that one.
        return ['columns' => ['name', 'color', 'role', 'archived_at'], 'delete' => fn (Status $status) => app(Statuses::class)->delete($this->admin, $status),
            'write' => function (array $v) {
                $statuses = app(Statuses::class);
                $existing = filled($v['role'] ?? null) ? Status::where('role', $v['role'])->first() : Status::where('name', trim((string) ($v['name'] ?? '')))->first();
                if (filled($v['role'] ?? null) && $existing === null) {
                    throw new CellRefused('role is not one of the roles a status carries.');
                }
                $status = $statuses->save($this->admin, $existing, self::pick($v, ['name', 'color']));
                if (filled($v['archived_at'] ?? null) && $status->role === null) {
                    $statuses->archive($this->admin, $status);
                }

                return $status;
            }];
    }

    private function writeLocations(): array
    {
        $fields = ['name', 'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'country', 'notes'];

        // manager_employee_id is the branch manager an export from an earlier version gives a location.
        return ['columns' => [...$fields, 'manager_employee_id', 'phones', 'custom', 'archived_at', 'image_file_id', 'image_focus_x', 'image_focus_y', 'latitude', 'longitude', 'coordinates_by_hand'],
            'raw' => ['image_file_id', 'image_focus_x', 'image_focus_y'], 'after' => ['asset_fields', 'employees'],
            'write' => function (array $v) use ($fields) {
                $lists = app(OrganizationLists::class);
                // Every pin comes with the location, entered by hand or looked up as it was, so nothing is looked up again.
                $byHand = filter_var($v['coordinates_by_hand'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $custom = $this->custom($v);
                $manager = $this->publicIdOf('employees', $v['manager_employee_id'] ?? null);
                if ($manager !== null) {
                    $managerField = $this->managerField ?? $this->addManagerField();
                    $custom[$managerField] = $manager;
                }
                $location = $lists->saveLocation($this->admin, null, [...self::pick($v, [...$fields, 'latitude', 'longitude']), 'phones' => self::json($v, 'phones'), 'custom' => $custom], $byHand,
                    mayBeEmpty: array_keys($this->employeeFields));
                // Kept only now: a refused location takes the field added for it back with it.
                $this->managerField = $managerField ?? $this->managerField;
                if (filled($v['image_file_id'] ?? null)) {
                    $this->locationImages[] = [$location, (string) $v['image_file_id'], $v['image_focus_x'] ?? null, $v['image_focus_y'] ?? null];
                }
                if (filled($v['archived_at'] ?? null)) {
                    $lists->archive($this->admin, $location);
                }

                return $location;
            },
            'update' => fn (Location $location, array $v) => app(OrganizationLists::class)->saveLocation($this->admin, $location, $v),
            'delete' => fn (Location $location) => app(OrganizationLists::class)->delete($this->admin, $location)];
    }

    /** Adds the Employee field an earlier version's branch managers go in, and returns its key. */
    private function addManagerField(): string
    {
        return app(CustomFields::class)->save($this->admin, null, ['label' => CustomFields::freeLabel('location', 'Branch manager'),
            'kind' => FieldKind::Employee->value, 'applies_to' => 'location'])->key;
    }

    /**
     * Sets each written location's image to the file the export named, once both are written, with its focus point, and
     * counts them. An image that is not linked, or a focus point that is refused, is reported with why.
     */
    public function linkLocationImages(): void
    {
        if ($this->locationImages !== []) {
            $this->report->imported['location_images'] = 0;
        }
        foreach ($this->locationImages as [$location, $filePublicId, $focusX, $focusY]) {
            $file = self::find(File::class, $this->links->id('files', $filePublicId));
            if ($file === null) {
                $this->report->leaveOut('location_images', $this->links->leftOut('files', $filePublicId) ?? 'The image is not a file in this export.');

                continue;
            }
            try {
                DB::transaction(fn () => app(LocationImage::class)->useStored($this->admin, $location, $file, $this->person));
                $this->report->imported['location_images']++;
            } catch (ValidationException $e) {
                $this->report->leaveOut('location_images', collect($e->errors())->flatten()->first() ?? 'The image could not be set.');

                continue;
            }
            if (filled($focusX) || filled($focusY)) {
                try {
                    DB::transaction(fn () => app(LocationImage::class)->focus($this->admin, $location, $focusX, $focusY));
                } catch (ValidationException $e) {
                    $this->report->leaveOut('location_image_focus', collect($e->errors())->flatten()->first() ?? 'The focus point could not be set.');
                }
            }
        }
    }

    private function writeDepartments(): array
    {
        return $this->listEntry(Department::class);
    }

    private function writeAccessories(): array
    {
        return $this->listEntry(Accessory::class);
    }

    /** @param  class-string<Department|Accessory>  $model */
    private function listEntry(string $model): array
    {
        return ['columns' => ['name', 'archived_at'], 'delete' => fn (Department|Accessory $entry) => app(OrganizationLists::class)->delete($this->admin, $entry),
            'write' => function (array $v) use ($model) {
                $entry = app(OrganizationLists::class)->create($this->admin, $model, (string) ($v['name'] ?? ''));
                if (filled($v['archived_at'] ?? null)) {
                    app(OrganizationLists::class)->archive($this->admin, $entry);
                }

                return $entry;
            }];
    }

    private function writeVendors(): array
    {
        $fields = ['name', 'provides', 'account_number', 'website', 'address', 'notes'];

        return ['columns' => [...$fields, 'custom', 'archived_at'], 'after' => ['asset_fields'], 'write' => function (array $v) use ($fields) {
            $vendor = app(Vendors::class)->save($this->admin, null, [...self::pick($v, $fields), 'custom' => $this->custom($v)]);
            if (filled($v['archived_at'] ?? null)) {
                app(Vendors::class)->archive($this->admin, $vendor);
            }

            return $vendor;
        },
            'update' => fn (Vendor $vendor, array $v) => app(Vendors::class)->save($this->admin, $vendor, $v),
            'delete' => fn (Vendor $vendor) => app(Vendors::class)->delete($this->admin, $vendor)];
    }

    private function writeVendorContacts(): array
    {
        return ['columns' => ['vendor_id', 'type', 'label', 'name', 'phones', 'emails', 'notes'], 'write' => function (array $v) {
            $vendor = self::find(Vendor::class, $v['vendor_id']);
            $kept = $vendor->contacts()->orderBy('sort')->get()->map(fn (VendorContact $c) => ['id' => $c->public_id, 'type' => $c->type, 'label' => $c->label,
                'name' => $c->name, 'phones' => $c->phones ?? [], 'emails' => $c->emails ?? [], 'notes' => $c->notes])->all();
            $new = [...self::pick($v, ['type', 'label', 'name', 'notes']), 'phones' => self::json($v, 'phones') ?? [], 'emails' => self::json($v, 'emails') ?? []];
            app(Vendors::class)->save($this->admin, $vendor, ['contacts' => [...$kept, $new]]);

            return $vendor->contacts()->orderByDesc('sort')->first();
        }];
    }

    private function writeContacts(): array
    {
        return ['columns' => ['name', 'role', 'email', 'phone', 'mobile', 'notes', 'is_primary'],
            'write' => fn (array $v) => app(Contacts::class)->add($this->admin, app(Tenancy::class)->organization(), $v)];
    }

    private function writeEmployees(): array
    {
        return ['columns' => ['name', 'email', 'location_id', 'department_id', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor', 'account_enabled'],
            'write' => fn (array $v) => app(Employees::class)->add($this->admin, $v)[0],
            'update' => fn (Employee $employee, array $v) => app(Employees::class)->save($this->admin, $employee, $v),
            'delete' => fn (Employee $employee) => app(Employees::class)->delete($this->admin, $employee)];
    }

    private function writeAssetFields(): array
    {
        // asset_type_id is the one type an export from an earlier version gives a field.
        return ['columns' => ['key', 'applies_to', 'asset_type_id', 'label', 'help', 'kind', 'options', 'required', 'archived_at'], 'raw' => ['key'],
            'write' => function (array $v) {
                $field = app(CustomFields::class)->save($this->admin, null, [...self::pick($v, ['applies_to', 'label', 'help', 'kind', 'required']),
                    'options' => self::json($v, 'options'), 'asset_type_ids' => array_filter([$v['asset_type_id'] ?? null])]);
                $this->fieldKeys[$v['key'] ?? ''] = $field->key;
                if ($field->kind === FieldKind::Employee) {
                    $this->employeeFields[$field->key] = true;
                }
                if (filled($v['archived_at'] ?? null)) {
                    app(CustomFields::class)->archive($this->admin, $field);
                }

                return $field;
            }];
    }

    private function writeAssetFieldAssetType(): array
    {
        return ['columns' => ['asset_field_id', 'asset_type_id'], 'write' => function (array $v) {
            $field = self::find(AssetField::class, $v['asset_field_id']);
            app(CustomFields::class)->save($this->admin, $field, ['asset_type_ids' => [...$field->types()->pluck('asset_types.id')->all(), $v['asset_type_id']]]);

            return null;
        }];
    }

    private function writeAssetTagSeries(): array
    {
        return ['columns' => ['name', 'kind', 'prefix', 'suffix', 'padding', 'start_number', 'end_number', 'default_for_user_id', 'archived_at'],
            'write' => function (array $v) {
                $series = app(TagSeries::class)->save($this->admin, null, Arr::except($v, ['archived_at']));
                if (filled($v['archived_at'] ?? null)) {
                    app(TagSeries::class)->archive($this->admin, $series);
                }

                return $series;
            }];
    }

    private function writeAssetTagRanges(): array
    {
        return ['columns' => ['asset_tag_series_id', 'user_id', 'first_number', 'last_number', 'note'], 'write' => function (array $v) {
            $series = self::find(AssetTagSeries::class, $v['asset_tag_series_id']);
            $kept = $series->ranges()->get()->map(fn ($r) => Arr::only($r->getAttributes(), ['user_id', 'first_number', 'last_number', 'note']))->all();
            app(TagSeries::class)->handOut($this->admin, $series, [...$kept, self::pick($v, ['user_id', 'first_number', 'last_number', 'note'])]);

            return null;
        }];
    }

    private function writeWarrantyContracts(): array
    {
        return ['columns' => ['vendor_id', 'name', 'order_number', 'contract_number', 'coverage', 'purchased_at', 'starts_at', 'ends_at', 'cost', 'notes'],
            'write' => fn (array $v) => app(WarrantyContracts::class)->save($this->admin, null, $v)];
    }

    private function writeDeviceModels(): array
    {
        return ['columns' => ['make', 'model', 'part_number', 'aliases', 'type_key', 'u_height', 'full_depth', 'typical_draw_w', 'max_draw_w', 'poe_budget_w', 'datasheet_url',
            'port_runs', 'specs'],
            'write' => function (array $v) {
                foreach (['aliases', 'port_runs', 'specs'] as $column) {
                    if (array_key_exists($column, $v)) {
                        $v[$column] = self::json($v, $column);
                    }
                }

                return app(OwnDeviceModels::class)->add($this->admin, $v);
            },
            'update' => fn (DeviceModel $model, array $v) => app(OwnDeviceModels::class)->update($this->admin, $model, $v),
            'delete' => fn (DeviceModel $model) => app(OwnDeviceModels::class)->delete($this->admin, $model)];
    }

    private function writeAssets(): array
    {
        $fields = ['asset_type_id', 'manufacturer_id', 'model', 'serial_number', 'asset_tag', 'name', 'condition', 'location_id', 'room_id', 'cluster_id', 'rack_units',
            'rack_depth', 'department_id', 'is_loaner', 'purchased_at', 'end_of_life_on', 'purchase_price', 'vendor_id', 'warranty_contract_id', 'order_number',
            'warranty_expires_at', 'notes'];

        return ['columns' => [...$fields, 'status_id', 'device_model_id', 'specs', 'identifiers', 'custom', 'port_count', 'power_watts', 'power_capacity_w', 'rack_id',
            'rack_u', 'rack_face', 'rack_side', 'shelf_id', 'disposed_at', 'disposal_method', 'disposal_reference', 'disposal_vendor_id'],
            'after' => ['asset_fields', 'asset_field_asset_type', 'racks', 'rack_items', 'clusters'],
            'write' => function (array $v) use ($fields) {
                // Disposing takes equipment off its location, so a disposed one's room is no longer at it.
                $data = [...self::pick($v, filled($v['disposed_at'] ?? null) ? array_diff($fields, ['room_id']) : $fields), 'specs' => self::json($v, 'specs'), 'identifiers' => self::json($v, 'identifiers'), 'custom' => $this->custom($v),
                    ...self::pick($v, ['mac_addresses'])];
                // Assigned and disposed are custody changes with actions of their own.
                $status = self::find(Status::class, $v['status_id'] ?? null);
                if ($status !== null && in_array($status->role, [null, 'available'], true)) {
                    $data['status_id'] = $status->getKey();
                }
                $asset = app(SaveAsset::class)($this->admin, null, $data, entry: self::find(DeviceModel::class, $v['device_model_id'] ?? null));
                $this->placeInRack($asset, $v);
                if (filled($v['port_count'] ?? null)) {
                    app(Ports::class)->setCount($this->admin, $asset, $v['port_count']);
                }
                if (filled($v['power_watts'] ?? null) || filled($v['power_capacity_w'] ?? null)) {
                    app(Power::class)->saveDraw($this->admin, $asset, self::pick($v, ['power_watts', 'power_capacity_w']));
                }
                if (filled($v['disposed_at'] ?? null)) {
                    $method = DisposalMethod::tryFrom((string) ($v['disposal_method'] ?? '')) ?? throw new CellRefused('disposal_method is not one of its choices.');
                    app(DisposeAsset::class)($asset->fresh(), $method, $this->admin, $v['disposal_reference'] ?? null, vendorId: $v['disposal_vendor_id'] ?? null);
                }

                return $asset;
            },
            'change' => fn (Asset $asset, array $v) => app(SaveAsset::class)($this->admin, $asset, array_key_exists('specs', $v) ? [...$v, 'specs' => self::json($v, 'specs')] : $v),
            'delete' => fn (Asset $asset) => app(DeleteAsset::class)($this->admin, $asset)];
    }

    private function writeAssetMacAddresses(): array
    {
        // Added to the ones the equipment has, disposed equipment included.
        return ['columns' => ['asset_id', 'address', 'label', 'port_id'], 'after' => ['ports'], 'write' => function (array $v) {
            $asset = self::find(Asset::class, $v['asset_id'] ?? null) ?? throw new CellRefused('The MAC address names no equipment in this export.');
            $port = self::find(Port::class, $v['port_id'] ?? null);

            return app(SaveAsset::class)->restoreMacAddress($this->admin, $asset, [...Arr::except($v, ['port_id']), 'port' => $port?->number]);
        }];
    }

    private function placeInRack(Asset $asset, array $v): void
    {
        $rack = self::find(Rack::class, $v['rack_id'] ?? null);
        if ($rack === null) {
            return;
        }
        $placement = app(RackPlacement::class);
        $warning = match (true) {
            filled($v['rack_side'] ?? null) => $placement->mountVertical($this->admin, $asset, $rack, (string) $v['rack_side']),
            ($shelf = self::find(RackItem::class, $v['shelf_id'] ?? null)) !== null => $placement->shelve($this->admin, $asset, $shelf),
            filled($v['rack_u'] ?? null) => $placement->place($this->admin, $asset, $rack, (int) $v['rack_u'], (int) ($v['rack_units'] ?? 1), $v['rack_depth'] ?? null, $v['rack_face'] ?? null),
            default => null,
        };
        if (is_string($warning)) {
            throw new CellRefused($warning);
        }
    }

    private function writeAssetCustody(): array
    {
        // The current holder is handed the equipment again; earlier holdings are history no class writes.
        return ['columns' => ['asset_id', 'employee_id', 'started_at', 'ended_at', 'start_note', 'due_back_on', 'accessories'], 'write' => function (array $v) {
            if (filled($v['ended_at'] ?? null)) {
                throw new RowLeftOut('Who held equipment before is history, which is not imported: only the current holder comes in. The history stays in the export zip.');
            }
            $employee = self::find(Employee::class, $v['employee_id'] ?? null);
            if ($employee === null) {
                throw new RowLeftOut('Equipment nobody holds needs no holding.');
            }

            return app(Custody::class)->assign(self::find(Asset::class, $v['asset_id']), $employee, $this->admin, $v['start_note'] ?? null,
                self::json($v, 'accessories') ?? [], $v['due_back_on'] ?? null, self::day($v['started_at'] ?? null));
        }];
    }

    /** The company's day of a stored time (UTC), or null when there is none. */
    private static function day(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $time) !== 1) {
                throw new InvalidFormatException($time);
            }

            return Carbon::parse($time, 'UTC')->local()->toDateString();
        } catch (InvalidFormatException) {
            throw new CellRefused('started_at is not a date.');
        }
    }

    private function writeSoftware(): array
    {
        return ['columns' => ['name', 'publisher', 'category', 'notes'], 'write' => fn (array $v) => app(Licenses::class)->addSoftware($this->admin, $v),
            'update' => fn (Software $software, array $v) => app(Licenses::class)->saveSoftware($this->admin, $software, $v),
            'delete' => fn (Software $software) => app(Licenses::class)->deleteSoftware($this->admin, $software)];
    }

    private function writeLicenses(): array
    {
        return ['columns' => ['software_id', 'name', 'kind', 'seats', 'license_key', 'vendor_id', 'order_number', 'purchased_on', 'term', 'expires_on', 'auto_renew',
            'cost', 'status', 'notes'],
            'write' => fn (array $v) => app(Licenses::class)->add($this->admin, self::find(Software::class, $v['software_id']), Arr::except($v, ['software_id'])),
            'update' => fn (License $license, array $v) => app(Licenses::class)->save($this->admin, $license, $v),
            'delete' => fn (License $license) => app(Licenses::class)->delete($this->admin, $license)];
    }

    private function writeLicenseSeats(): array
    {
        return ['columns' => ['license_id', 'employee_id', 'asset_id', 'virtual_machine_id', 'note'], 'delete' => fn (LicenseSeat $seat) => app(Seats::class)->takeBack($this->admin, $seat),
            'write' => function (array $v) {
                $holder = self::find(Employee::class, $v['employee_id'] ?? null) ?? self::find(Asset::class, $v['asset_id'] ?? null)
                    ?? self::find(VirtualMachine::class, $v['virtual_machine_id'] ?? null) ?? throw new CellRefused('The seat names nobody to hold it.');

                return app(Seats::class)->give($this->admin, self::find(License::class, $v['license_id']), $holder, $v['note'] ?? null);
            }];
    }

    private function writeLicenseSubscribers(): array
    {
        return ['columns' => ['license_id', 'user_id'], 'write' => function (array $v) {
            app(Licenses::class)->remindMe(self::find(User::class, $v['user_id']), self::find(License::class, $v['license_id']), true);

            return null;
        }];
    }

    private function writeServices(): array
    {
        return ['columns' => ['name', 'kind', 'vendor_id', 'internal', 'account_number', 'provider_id', 'reference', 'portal_url', 'cost', 'term', 'quantity', 'purchased_on',
            'expires_on', 'auto_renew', 'status', 'dns_host', 'dns_service_id', 'hostnames', 'issuer', 'notes'],
            'write' => fn (array $v) => app(Services::class)->add($this->admin, $v),
            'update' => fn (Service $service, array $v) => app(Services::class)->save($this->admin, $service, $v),
            'delete' => fn (Service $service) => app(Services::class)->delete($this->admin, $service)];
    }

    private function writeServiceSubscribers(): array
    {
        return ['columns' => ['service_id', 'user_id'], 'write' => function (array $v) {
            $service = self::find(Service::class, $v['service_id']);
            app(Services::class)->subscribers($this->admin, $service, [...$service->subscribers()->pluck('users.id')->all(), $v['user_id']]);

            return null;
        }];
    }

    private function writeDocPageService(): array
    {
        return ['columns' => ['service_id', 'doc_page_id'], 'write' => function (array $v) {
            $service = self::find(Service::class, $v['service_id']);
            app(Services::class)->save($this->admin, $service, ['doc_page_ids' => [...$service->relatedDocs()->pluck('doc_pages.id')->all(), $v['doc_page_id']]]);

            return null;
        }];
    }

    private function writeLinks(): array
    {
        return ['columns' => ['organization_id', 'name', 'url', 'category', 'sign_in', 'sign_in_note', 'username', 'notes', 'archived_at'], 'write' => function (array $v) {
            $link = app(Links::class)->add($this->admin, [...Arr::except($v, ['organization_id', 'archived_at']), 'every_client' => $v['every_client'] ?? ($v['organization_id'] ?? null) === null]);
            if (filled($v['archived_at'] ?? null)) {
                app(Links::class)->archive($this->admin, $link);
            }

            return $link;
        },
            'update' => fn (Link $link, array $v) => app(Links::class)->save($this->admin, $link, $v),
            'delete' => fn (Link $link) => app(Links::class)->delete($this->admin, $link)];
    }

    private function writeLinkSubjects(): array
    {
        return ['columns' => ['link_id', 'subject_id'], 'write' => function (array $v) {
            $link = self::find(Link::class, $v['link_id']);
            $subjects = $link->subjects()->get()->map(fn ($s) => $s->subject)->filter()->all();
            app(Links::class)->save($this->admin, $link, ['subjects' => [...$subjects, $v['subject_id'] ?? throw new CellRefused('subject_id names no record in this export.')]]);

            return null;
        }];
    }

    private function writeLinkStars(): array
    {
        return ['columns' => ['link_id', 'user_id'], 'write' => function (array $v) {
            app(Links::class)->star(self::find(User::class, $v['user_id']), self::find(Link::class, $v['link_id']));

            return null;
        }];
    }

    private function writeLookups(): array
    {
        // A lookup keeps who ran it and when: the history is the record, so it is not run again.
        return ['columns' => ['tool', 'target', 'selector', 'user_id', 'incomplete', 'result', 'created_at'], 'write' => function (array $v) {
            $incomplete = filter_var($v['incomplete'] ?? '0', FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? throw new CellRefused('incomplete is not yes or no.');

            return app(Lookups::class)->restore(self::find(User::class, $v['user_id'] ?? null), (string) ($v['tool'] ?? ''), (string) ($v['target'] ?? ''),
                self::json($v, 'result'), $incomplete, self::time($v['created_at'] ?? null, 'created_at'), ($v['selector'] ?? '') === '' ? null : (string) $v['selector']);
        }];
    }

    /** A stored time (UTC) from the file. */
    private static function time(?string $time, string $column): Carbon
    {
        try {
            if ($time === null || preg_match('/^\d{4}-\d{2}-\d{2}/', $time) !== 1) {
                throw new InvalidFormatException((string) $time);
            }

            return Carbon::parse($time, 'UTC');
        } catch (InvalidFormatException) {
            throw new CellRefused("{$column} is not a time.");
        }
    }

    private function writeTasks(): array
    {
        return ['columns' => ['title', 'notes', 'due_on', 'assigned_to_user_id', 'subject_id', 'completed_at'], 'write' => function (array $v) {
            $about = ($v['subject_id'] ?? null) instanceof Asset ? $v['subject_id'] : null;
            $task = app(Tasks::class)->add($this->admin, self::pick($v, ['title', 'notes', 'due_on', 'assigned_to_user_id']), $about);
            if (filled($v['completed_at'] ?? null)) {
                app(Tasks::class)->complete($this->admin, $task);
            }

            return $task;
        }];
    }

    private function writeChanges(): array
    {
        return ['columns' => ['title', 'reason', 'ticket_url', 'description', 'rollback', 'status', 'planned_for', 'done_at', 'requested_by_employee_id',
            'requested_by_user_id', 'requested_by_text', 'done_by_user_id', 'approved_by_user_id', 'approved_at'], 'after' => ['employees', 'users'],
            'write' => function (array $v) {
                $approver = filled($v['approved_at'] ?? null) ? self::find(User::class, $v['approved_by_user_id'] ?? null) ?? $this->person : null;
                $status = (string) ($v['status'] ?? '');
                $data = [...self::pick($v, ['title', 'reason', 'ticket_url', 'description', 'rollback', 'planned_for', 'done_at', 'requested_by_text']),
                    'title' => (string) ($v['title'] ?? ''), 'reason' => (string) ($v['reason'] ?? ''),
                    'requested_by' => $this->publicIdOf('employees', $v['requested_by_employee_id'] ?? null) ?? $this->publicIdOf('users', $v['requested_by_user_id'] ?? null),
                    'done_by' => $this->publicIdOf('users', $v['done_by_user_id'] ?? null)];
                if (! array_key_exists($status, Change::STATUSES)) {
                    throw new CellRefused('status is not one of its choices.');
                }
                $change = app(SaveChange::class)($this->admin, null, [...$data, 'status' => $approver ? 'planned' : $status], $this->person);
                if ($approver !== null) {
                    app(SaveChange::class)->approve($this->admin, $change, $approver);
                    $change = app(SaveChange::class)($this->admin, $change->fresh(), [...$data, 'status' => $status], $this->person);
                }

                return $change;
            }];
    }

    private function changeData(Change $change): array
    {
        return ['title' => $change->title, 'reason' => $change->reason, 'ticket_url' => $change->ticket_url, 'description' => $change->description,
            'rollback' => $change->rollback, 'status' => $change->status, 'planned_for' => $change->planned_for, 'done_at' => $change->done_at,
            'requested_by_text' => $change->requested_by_text,
            'requested_by' => $this->publicIdOf('employees', $change->requested_by_employee_id) ?? $this->publicIdOf('users', $change->requested_by_user_id),
            'done_by' => $this->publicIdOf('users', $change->done_by_user_id),
            'targets' => ChangeTarget::where('change_id', $change->getKey())->get()->map(fn (ChangeTarget $t) => ['kind' => $t->kind, 'label' => $t->label,
                'record' => $t->subject_type === null ? null : $this->morphPublicId($t->subject_type, $t->subject_id)])->all(),
            'files' => ChangeFile::where('change_id', $change->getKey())->get()->map(fn (ChangeFile $f) => ['file' => $this->publicIdOf('files', $f->file_id), 'role' => $f->role])->all()];
    }

    private function morphPublicId(string $type, int $id): ?string
    {
        $class = Relation::getMorphedModel($type) ?? $type;

        return class_exists($class) ? $this->publicIdOf((new $class)->getTable(), $id) : null;
    }

    private function writeChangeTargets(): array
    {
        return ['columns' => ['change_id', 'kind', 'subject_id', 'label'], 'write' => function (array $v) {
            $change = self::find(Change::class, $v['change_id']);
            $data = $this->changeData($change);
            $record = $v['subject_id'] ?? null;
            $data['targets'][] = ['kind' => (string) ($v['kind'] ?? ''), 'label' => $v['label'] ?? null, 'record' => $record instanceof Model ? $record->getAttribute('public_id') : null];
            app(SaveChange::class)($this->admin, $change, $data, $this->person);

            return null;
        }];
    }

    private function writeChangeFiles(): array
    {
        return ['columns' => ['change_id', 'file_id', 'role'], 'after' => ['file_versions'], 'write' => function (array $v) {
            $change = self::find(Change::class, $v['change_id']);
            $data = $this->changeData($change);
            $data['files'][] = ['file' => $this->publicIdOf('files', $v['file_id']), 'role' => $v['role'] ?? null];
            app(SaveChange::class)($this->admin, $change, $data, $this->person);

            return null;
        }];
    }

    private function writeChecklistTemplates(): array
    {
        return ['columns' => ['name', 'description', 'applies_to', 'collect_equipment', 'steps', 'archived_at'], 'write' => function (array $v) {
            $template = app(ChecklistTemplates::class)->save($this->admin, null, [...self::pick($v, ['name', 'description', 'applies_to', 'collect_equipment']),
                'steps' => self::json($v, 'steps')]);
            if (filled($v['archived_at'] ?? null)) {
                app(ChecklistTemplates::class)->archive($this->admin, $template);
            }

            return $template;
        }];
    }

    private function writeChecklists(): array
    {
        return ['columns' => ['template_id', 'name', 'subject_id', 'assigned_to_user_id', 'due_on', 'cancelled_at'], 'write' => function (array $v) {
            $template = self::find(ChecklistTemplate::class, $v['template_id'] ?? null) ?? throw new CellRefused('template_id names no checklist in this export.');
            $subject = $v['subject_id'] ?? null;
            if (! $subject instanceof Employee && ! $subject instanceof Asset) {
                throw new CellRefused('subject_id names no employee or equipment in this export.');
            }
            $checklists = app(Checklists::class);
            try {
                $checklist = $checklists->start($this->admin, $template, $subject, $v['due_on'] ?? null, $v['assigned_to_user_id'] ?? null);
            } catch (ValidationException $e) {
                if (! array_key_exists('assigned_to_user_id', $e->errors())) {
                    throw $e;
                }
                $checklist = $checklists->start($this->admin, $template, $subject, $v['due_on'] ?? null);
                $this->report->empty('checklists', 'assigned_to_user_id');
            }
            if (filled($v['name'] ?? null) && $v['name'] !== $checklist->name) {
                $checklists->save($this->admin, $checklist, ['name' => $v['name']]);
            }
            if (filled($v['cancelled_at'] ?? null)) {
                $checklists->cancel($this->admin, $checklist);
            }

            return $checklist;
        }];
    }

    private function writeChecklistItems(): array
    {
        return ['columns' => ['checklist_id', 'position', 'title', 'details', 'done_at'], 'write' => function (array $v) {
            $checklist = self::find(Checklist::class, $v['checklist_id']);
            $checklists = app(Checklists::class);
            $step = $checklist->items()->where('position', (int) ($v['position'] ?? -1))->where('title', (string) ($v['title'] ?? ''))->first()
                ?? $checklists->addStep($this->admin, $checklist, (string) ($v['title'] ?? ''), $v['details'] ?? null);
            if (filled($v['done_at'] ?? null) && $checklist->cancelled_at === null) {
                $checklists->tick($this->admin, $checklist, $step);
            }

            return $step;
        }];
    }

    /** The folders of a file from before documentation spaces, kept until finishSpaces() makes spaces of them. */
    private function writeDocFolders(): array
    {
        return ['columns' => ['name', 'parent_id'], 'parents' => 'parent_id', 'write' => function (array $v, string $publicId) {
            SavePage::authorize($this->admin);
            $name = trim((string) ($v['name'] ?? ''));
            if ($name === '') {
                throw new CellRefused('Name the folder.');
            }
            if (mb_strlen($name) > 255) {
                throw new CellRefused('Folder names are up to 255 characters.');
            }
            $id = count($this->folders) + 1;
            $this->folders[] = (object) ['id' => $id, 'parent_id' => $v['parent_id'] ?? null, 'organization_id' => app(Tenancy::class)->organization()->getKey(), 'name' => $name, 'updated_at' => now()];
            $this->links->set('doc_folders', $publicId, $id);

            return null;
        }];
    }

    private function writeDocAttachments(): array
    {
        return ['columns' => ['organization_id', 'original_name'], 'write' => function (array $v, string $publicId) {
            $name = FileName::clean($v['original_name'] ?? null);

            return $this->stored('doc_attachments', $publicId, $name, fn (UploadedFile $upload) => app(Attachments::class)->store($this->admin, null, $upload, $this->admin));
        }];
    }

    private function writeDocSpaces(): array
    {
        return ['columns' => ['name', 'description', 'home_page_id', 'sort', 'archived_at'], 'raw' => ['home_page_id'], 'write' => function (array $v) {
            $space = app(Spaces::class)->create($this->admin, (string) ($v['name'] ?? ''), $v['description'] ?? null, $this->person, sort: isset($v['sort']) ? (int) $v['sort'] : null);
            if (filled($v['home_page_id'] ?? null)) {
                $this->homePages[$v['home_page_id']] = $space->homePage;
            }
            if (filled($v['archived_at'] ?? null)) {
                $this->archivedSpaces[$space->getKey()] = $space;
            }

            return $space;
        }];
    }

    private function writeDocSpaceStars(): array
    {
        return ['columns' => ['doc_space_id', 'user_id'], 'write' => function (array $v) {
            app(Spaces::class)->star(User::findOrFail($v['user_id']), self::find(DocSpace::class, $v['doc_space_id']));

            return null;
        }];
    }

    private function writeDocPages(): array
    {
        return ['columns' => ['title', 'body', 'space_id', 'parent_id', 'folder_id', 'pinned', 'sort', 'position', 'archived_at', 'archived_with_space'], 'parents' => 'parent_id', 'after' => ['doc_folders', 'doc_attachments'], 'write' => function (array $v, string $publicId) {
            $home = $this->homePages[$publicId] ?? null;
            $page = app(SavePage::class)($this->admin, $home ?? new DocPage, (string) ($v['title'] ?? ''), $this->attachmentLinks($v['body'] ?? null),
                self::find(DocPage::class, $v['parent_id'] ?? null), $this->person,
                isset($v['sort']) ? (int) $v['sort'] : null, pinned: (bool) ($v['pinned'] ?? false),
                space: $this->foldersBecomeSpaces ? false : self::find(DocSpace::class, $v['space_id'] ?? null),
                position: $home === null && isset($v['position']) ? (int) $v['position'] : null);
            if (isset($v['folder_id'])) {
                $this->folderOf[$page->getKey()] = $v['folder_id'];
            }
            $withSpace = ($v['archived_with_space'] ?? false) && isset($this->archivedSpaces[$page->space_id]);
            if (filled($v['archived_at'] ?? null) && ! $withSpace) {
                app(SavePage::class)->archive($this->admin, $page);
            }

            return $page;
        }, 'update' => fn (DocPage $page, array $v) => app(SavePage::class)($this->admin, $page, $page->title, $page->body, self::find(DocPage::class, $v['parent_id']), $this->person)];
    }

    private function attachmentLinks(?string $body): ?string
    {
        return $body === null ? null : preg_replace_callback('#/docs/files/(att_[A-Za-z0-9]{10})(?![A-Za-z0-9])#', fn (array $m) => '/docs/files/'
            .($this->publicIdOf('doc_attachments', $this->links->id('doc_attachments', $m[1])) ?? $m[1]), $body);
    }

    private function writeFiles(): array
    {
        return ['columns' => ['kind', 'name', 'description'], 'write' => function (array $v, string $publicId) {
            if (($v['kind'] ?? null) !== File::SNIPPET) {
                $name = FileName::clean($v['name'] ?? null);

                return $this->stored('files', $publicId, $name, fn (UploadedFile $upload) => isset($this->photos[$publicId])
                    ? app(RecordPhotos::class)->store($this->admin, $upload, $this->person, $v['name'] ?? $name, $v['description'] ?? null)
                    : app(SaveFile::class)->upload($this->admin, null, $upload, $this->person, $v['name'] ?? $name, $v['description'] ?? null));
            }
            $this->snippets[$publicId] = ['name' => (string) ($v['name'] ?? ''), 'description' => $v['description'] ?? null];

            return null;
        }];
    }

    private function writeFileSubjects(): array
    {
        return ['columns' => ['file_id', 'subject_id'], 'write' => function (array $v) {
            $subject = $v['subject_id'] ?? null;
            if (! $subject instanceof Model) {
                throw new CellRefused('subject_id names no record in this export.');
            }
            try {
                app(self::takesAnyFile($subject->getMorphClass()) ? RecordFiles::class : RecordPhotos::class)->attach($this->admin, $subject, self::find(File::class, $v['file_id']));
            } catch (ValidationException $e) {
                throw new RowLeftOut(collect($e->errors())->flatten()->first() ?? 'The file could not be linked.');
            }

            return null;
        }];
    }

    private function writeFileVersions(): array
    {
        return ['columns' => ['file_id', 'parts', 'note'], 'raw' => ['file_id'], 'after' => ['files'], 'write' => function (array $v) {
            $filePublicId = (string) ($v['file_id'] ?? '');
            if ($reason = $this->links->leftOut('files', $filePublicId)) {
                throw new RowLeftOut($reason);
            }
            $file = self::find(File::class, $this->links->id('files', $filePublicId));
            if ($file !== null && ! $file->isSnippet()) {
                throw new RowLeftOut('An uploaded file comes in as one version, its current content. Its earlier versions stay in the export zip.');
            }
            $snippet = $this->snippets[$filePublicId] ?? null;
            if ($file === null && $snippet === null) {
                throw new CellRefused('file_id names no file in this export.');
            }
            $file = app(SaveFile::class)->snippet($this->admin, $file, $file?->name ?? $snippet['name'], $file?->description ?? $snippet['description'],
                self::json($v, 'parts') ?? [], $this->person, $v['note'] ?? null);
            $this->links->set('files', $filePublicId, $file->getKey());

            return $file->currentVersion;
        }];
    }

    private function writeLabelTemplates(): array
    {
        return ['columns' => ['name', 'width_in', 'height_in', 'dpi', 'code', 'lines', 'free_text', 'is_default'], 'write' => function (array $v) {
            $size = rtrim(rtrim((string) ($v['width_in'] ?? ''), '0'), '.').'x'.rtrim(rtrim((string) ($v['height_in'] ?? ''), '0'), '.');

            return app(LabelTemplates::class)->save($this->admin, null, [...$v, 'lines' => self::json($v, 'lines'),
                'size' => array_key_exists($size, LabelTemplate::SIZES) ? $size : 'custom']);
        }];
    }

    private function writeVlans(): array
    {
        return ['columns' => ['number', 'name', 'description'], 'after' => ['locations'],
            'write' => fn (array $v, string $publicId) => app(Vlans::class)->add($this->admin, [...$v, ...$this->placedAt('vlans', $publicId)]),
            'update' => fn (Vlan $vlan, array $v) => app(Vlans::class)->save($this->admin, $vlan, $v),
            'delete' => fn (Vlan $vlan) => app(Vlans::class)->delete($this->admin, $vlan)];
    }

    /** Written with each VLAN, from the rows read ahead. */
    private function writeLocationVlan(): array
    {
        return ['columns' => [], 'write' => fn () => null];
    }

    private function writeSubnets(): array
    {
        return ['columns' => ['network', 'name', 'vlan_id', 'gateway', 'dns_servers', 'dhcp_start', 'dhcp_end', 'description'], 'after' => ['locations'],
            'write' => fn (array $v, string $publicId) => app(Subnets::class)->add($this->admin, [...$v, ...($v['vlan_id'] ?? null ? [] : $this->placedAt('subnets', $publicId))]),
            'update' => fn (Subnet $subnet, array $v) => app(Subnets::class)->save($this->admin, $subnet, $v),
            'delete' => fn (Subnet $subnet) => app(Subnets::class)->delete($this->admin, $subnet)];
    }

    /** Written with each subnet, from the rows read ahead. */
    private function writeLocationSubnet(): array
    {
        return ['columns' => [], 'write' => fn () => null];
    }

    private function writeIpRanges(): array
    {
        return ['columns' => ['subnet_id', 'name', 'start_address', 'end_address', 'note'],
            'write' => fn (array $v) => app(Subnets::class)->addRange($this->admin, self::find(Subnet::class, $v['subnet_id']), Arr::except($v, ['subnet_id']))];
    }

    private function writeIpAddresses(): array
    {
        return ['columns' => ['subnet_id', 'address', 'kind', 'asset_id', 'virtual_machine_id', 'holder', 'hostname', 'note'],
            'write' => fn (array $v) => app(Subnets::class)->addAddress($this->admin, self::find(Subnet::class, $v['subnet_id']), Arr::except($v, ['subnet_id'])),
            'update' => fn (IpAddress $ip, array $v) => app(Subnets::class)->saveAddress($this->admin, $ip, $v),
            'delete' => fn (IpAddress $ip) => app(Subnets::class)->deleteAddress($this->admin, $ip)];
    }

    private function writePrivateNetworks(): array
    {
        return ['columns' => ['name', 'kind', 'notes'], 'write' => fn (array $v) => app(PrivateNetworks::class)->add($this->admin, $v)];
    }

    private function writeCircuits(): array
    {
        return ['columns' => ['vendor_id', 'owned', 'circuit_id', 'secondary_circuit_id', 'kind', 'internet_service', 'speed', 'line_number', 'imei', 'sim_iccid', 'status',
            'a_location_id', 'a_asset_id', 'z_location_id', 'z_asset_id', 'private_network_id', 'subnet_id', 'upstream_circuit_id', 'replaces_circuit_id', 'support_phone',
            'account_number', 'billing_account_number', 'internal_account_number', 'monthly_cost', 'planned_install_on', 'installed_on', 'disconnected_on', 'notes'],
            'write' => fn (array $v) => app(Circuits::class)->add($this->admin, $v, asRecorded: true),
            'update' => fn (Circuit $circuit, array $v) => app(Circuits::class)->save($this->admin, $circuit, $v, asRecorded: true),
            'add' => fn (array $v) => app(Circuits::class)->add($this->admin, $v),
            'change' => fn (Circuit $circuit, array $v) => app(Circuits::class)->save($this->admin, $circuit, $v),
            'restore' => fn (Circuit $circuit, array $v) => app(Circuits::class)->save($this->admin, $circuit, $v, asRecorded: true),
            'delete' => fn (Circuit $circuit) => app(Circuits::class)->delete($this->admin, $circuit)];
    }

    private function writePublishedServices(): array
    {
        return ['columns' => ['circuit_id', 'name', 'kind', 'external_address', 'internal_address', 'ports', 'asset_id', 'notes'],
            'write' => fn (array $v) => app(PublishedServices::class)->add($this->admin, self::find(Circuit::class, $v['circuit_id']), Arr::except($v, ['circuit_id']))];
    }

    private function writeClusters(): array
    {
        return ['columns' => ['name', 'platform', 'location_id', 'management_url', 'notes', 'archived_at'], 'write' => function (array $v) {
            $cluster = app(Clusters::class)->add($this->admin, Arr::except($v, ['archived_at']));
            if (filled($v['archived_at'] ?? null)) {
                app(Clusters::class)->archive($this->admin, $cluster);
            }

            return $cluster;
        },
            'update' => fn (Cluster $cluster, array $v) => app(Clusters::class)->save($this->admin, $cluster, $v),
            'delete' => fn (Cluster $cluster) => app(Clusters::class)->delete($this->admin, $cluster)];
    }

    private function writeVirtualMachines(): array
    {
        return ['columns' => ['kind', 'name', 'hostname', 'cluster_id', 'host_asset_id', 'status', 'os', 'os_version', 'vendor_id', 'vcpus', 'memory_gb', 'disks',
            'custom', 'notes', 'decommissioned_at'], 'after' => ['asset_fields'], 'write' => function (array $v) {
                $status = ($v['status'] ?? null) === 'decommissioned' ? 'inactive' : ($v['status'] ?? null);
                $vm = app(VirtualMachines::class)->add($this->admin, [...Arr::except($v, ['custom', 'decommissioned_at']), 'status' => $status, 'custom' => $this->custom($v)]);
                if (filled($v['decommissioned_at'] ?? null)) {
                    app(VirtualMachines::class)->decommission($this->admin, $vm);
                }

                return $vm;
            },
            'update' => fn (VirtualMachine $vm, array $v) => app(VirtualMachines::class)->save($this->admin, $vm, $v),
            'delete' => fn (VirtualMachine $vm) => app(VirtualMachines::class)->delete($this->admin, $vm)];
    }

    private function writeRooms(): array
    {
        return ['columns' => ['location_id', 'name', 'floor', 'notes'],
            'write' => fn (array $v) => app(Rooms::class)->add($this->admin, self::find(Location::class, $v['location_id']), Arr::except($v, ['location_id']))];
    }

    private function writeRacks(): array
    {
        return ['columns' => ['location_id', 'room_id', 'name', 'type', 'height_u', 'usable_u', 'numbering', 'depth_in', 'notes'],
            'write' => fn (array $v) => app(Racks::class)->add($this->admin, $v),
            'update' => fn (Rack $rack, array $v) => app(Racks::class)->save($this->admin, $rack, $v),
            'delete' => fn (Rack $rack) => app(Racks::class)->delete($this->admin, $rack)];
    }

    private function writeRackItems(): array
    {
        return ['columns' => ['rack_id', 'kind', 'label', 'rack_u', 'rack_units', 'rack_depth', 'rack_face', 'notes'],
            'write' => fn (array $v) => app(Racks::class)->addItem($this->admin, self::find(Rack::class, $v['rack_id']), Arr::except($v, ['rack_id']))];
    }

    private function writePowerCircuits(): array
    {
        return ['columns' => ['room_id', 'name', 'panel', 'breaker', 'voltage', 'amps', 'receptacle', 'note'],
            'write' => fn (array $v) => app(Power::class)->addCircuit($this->admin, self::find(Room::class, $v['room_id']), Arr::except($v, ['room_id']))];
    }

    private function writePowerFeeds(): array
    {
        return ['columns' => ['asset_id', 'power_circuit_id', 'source_asset_id', 'outlet', 'side'], 'write' => function (array $v) {
            $source = self::find(PowerCircuit::class, $v['power_circuit_id'] ?? null) ?? self::find(Asset::class, $v['source_asset_id'] ?? null)
                ?? throw new CellRefused('The feed names no source in this export.');

            return app(Power::class)->addFeed($this->admin, self::find(Asset::class, $v['asset_id']), $source, $v['outlet'] ?? null, $v['side'] ?? null);
        }];
    }

    private function writeLags(): array
    {
        return ['columns' => ['asset_id', 'name', 'protocol', 'note'],
            'write' => fn (array $v) => app(Ports::class)->addLag($this->admin, self::find(Asset::class, $v['asset_id']), [...Arr::except($v, ['asset_id']), 'ports' => []])];
    }

    private function portData(Port $port): array
    {
        return [...Arr::only($port->getAttributes(), ['name', 'kind', 'speed', 'poe', 'technology', 'mode', 'note', 'is_uplink', 'tagged_all']),
            'native_vlan' => $this->publicIdOf('vlans', $port->native_vlan_id), 'lag' => $this->publicIdOf('lags', $port->lag_id),
            'tagged' => $port->taggedVlans()->pluck('public_id')->all()];
    }

    private function writePorts(): array
    {
        return ['columns' => ['asset_id', 'number', 'name', 'kind', 'speed', 'poe', 'technology', 'is_uplink', 'mode', 'native_vlan_id', 'tagged_all', 'lag_id', 'note'],
            'write' => function (array $v) {
                $asset = self::find(Asset::class, $v['asset_id']);
                $number = (int) ($v['number'] ?? 0);

                return app(Ports::class)->restore($this->admin, $asset, $number, [...Arr::except($v, ['asset_id', 'number', 'native_vlan_id', 'lag_id']),
                    'native_vlan' => $this->publicIdOf('vlans', $v['native_vlan_id'] ?? null), 'lag' => $this->publicIdOf('lags', $v['lag_id'] ?? null)]);
            }];
    }

    private function writePortVlan(): array
    {
        return ['columns' => ['port_id', 'vlan_id'], 'write' => function (array $v) {
            $port = self::find(Port::class, $v['port_id']);
            $data = $this->portData($port);
            $data['tagged'][] = $this->publicIdOf('vlans', $v['vlan_id']);
            app(Ports::class)->save($this->admin, self::find(Asset::class, $port->asset_id), (int) $port->number, $data);

            return null;
        }];
    }

    private function writeConnections(): array
    {
        // After the ports: writing a port also writes what it connects to.
        return ['columns' => ['a_asset_id', 'a_port', 'a_side', 'a_circuit_id', 'z_asset_id', 'z_port', 'z_side', 'z_circuit_id', 'cable_label', 'cable_type',
            'cable_color', 'cable_length', 'cable_length_unit', 'note'], 'after' => ['ports', 'port_vlan'], 'delete' => fn (Connection $connection) => app(Cables::class)->disconnect($this->admin, $connection),
            'write' => function (array $v) {
                [$here, $there] = ($v['a_asset_id'] ?? null) !== null ? ['a', 'z'] : ['z', 'a'];
                $asset = self::find(Asset::class, $v[$here.'_asset_id'] ?? null) ?? throw new CellRefused('The connection names no equipment in this export.');

                return app(Cables::class)->connect($this->admin, $asset, [
                    'port' => $v[$here.'_port'] ?? null, 'side' => $v[$here.'_side'] ?? null, 'other_asset_id' => $v[$there.'_asset_id'] ?? null,
                    'other_port' => $v[$there.'_port'] ?? null, 'other_side' => $v[$there.'_side'] ?? null,
                    'other_circuit_id' => $v[$there.'_circuit_id'] ?? $v[$here.'_circuit_id'] ?? null,
                    ...self::pick($v, ['cable_label', 'cable_type', 'cable_color', 'cable_length', 'cable_length_unit', 'note'])]);
            }];
    }

    private function writeCircuitMaps(): array
    {
        return ['columns' => ['positions'], 'after' => ['locations', 'private_networks'], 'write' => function (array $v) {
            $positions = [];
            foreach (self::json($v, 'positions') ?? [] as $key => $position) {
                $node = $key === CircuitMaps::INTERNET ? $key : $this->publicIdOf('locations', $this->links->id('locations', (string) $key))
                    ?? $this->publicIdOf('private_networks', $this->links->id('private_networks', (string) $key));
                if ($node !== null) {
                    $positions[$node] = $position;
                }
            }
            if ($positions !== []) {
                app(CircuitMaps::class)->place($this->admin, $positions);
            }

            return null;
        }];
    }
}
