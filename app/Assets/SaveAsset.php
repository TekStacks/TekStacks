<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Catalog\CustomValues;
use App\Catalog\ModelMatch;
use App\Features\CompanyLimits;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetMacAddress;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Room;
use App\Models\Status;
use App\Network\PortLayout;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Virtualization\Hosts;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Adds or edits one piece of equipment. The equipment form and the API both call
 * it. Foreign keys arrive as integer keys already resolved inside the tenant; everything about them that matters is
 * checked again here: the client, the status a person may set, the room's location.
 *
 * On an edit, only the fields given change. Status and location changes are custody moves. `mac_addresses` is the
 * equipment's whole list of MAC addresses, each changed, added or removed to match; a `mac_address` in `specs` is one
 * address, added when the equipment does not have it, removing none.
 */
final class SaveAsset
{
    public const FIELDS = [
        'asset_type_id', 'manufacturer_id', 'model', 'serial_number', 'asset_tag', 'name', 'status_id', 'condition', 'location_id', 'room_id', 'cluster_id', 'rack_units', 'rack_depth', 'department_id',
        'is_loaner', 'purchased_at', 'end_of_life_on', 'purchase_price', 'vendor_id', 'warranty_contract_id', 'order_number', 'warranty_expires_at', 'notes',
    ];

    /** Types that sit in a rack, and so have a height and depth. */
    public const RACK_MOUNT = ['server', 'network', 'switch', 'router', 'firewall', 'storage', 'ups', 'pdu', 'patch_panel', 'console_server'];

    /**
     * @param  array<string, mixed>  $data  any of FIELDS, plus specs, identifiers, custom and mac_addresses (each with
     *                                      address, label, the id of the one it changes, and the number of one of the
     *                                      equipment's own ports, null for none, left as it is when not given)
     * @param  AssetTagSeries|null  $series  on an add with no tag typed: take the next tag from it
     * @param  DeviceModel|null  $entry  the device library entry the person chose; kept only while the model matches it
     * @param  Employee|null  $assignTo  on an add: hand it to them once saved
     */
    public function __invoke(?Actor $actor, ?Asset $asset, array $data, ?AssetTagSeries $series = null, ?DeviceModel $entry = null, ?Employee $assignTo = null): Asset
    {
        $creating = $asset === null;
        Authorize::to($actor, $creating ? 'assets.create' : 'assets.update');
        if (! $creating && $asset->isDisposed()) {
            throw new Conflict('Disposed equipment cannot be changed.');
        }
        if ($assignTo !== null) {
            Authorize::to($actor, 'assets.assign');
        }

        $data = $this->normalize($asset, Arr::only($data, [...self::FIELDS, 'specs', 'identifiers', 'custom', 'mac_addresses']));
        $this->validate($asset, $data, $series !== null);

        return DB::transaction(fn () => $this->persist($actor, $asset, $data, $series, $entry, $assignTo));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(?Asset $asset, array $data): array
    {
        foreach (['model', 'serial_number', 'asset_tag', 'name', 'order_number'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
            }
        }
        if (array_key_exists('specs', $data)) {
            $data['specs'] = array_filter($data['specs'] ?? [], fn ($v) => $v !== null && $v !== '') ?: null;
            // One MAC address, as the import column and the API's spec field carry it: not a spec.
            if (isset($data['specs']['mac_address'])) {
                $data['mac_address'] = $data['specs']['mac_address'];
                unset($data['specs']['mac_address']);
                $data['specs'] = $data['specs'] ?: null;
            }
        }
        if (array_key_exists('mac_addresses', $data)) {
            $data['mac_addresses'] = array_filter(array_map(fn ($row) => is_array($row) ? [
                'id' => is_string($row['id'] ?? null) ? $row['id'] : null,
                'address' => is_string($row['address'] ?? null) ? trim($row['address']) : ($row['address'] ?? null),
                'label' => filled($row['label'] ?? null) ? trim((string) $row['label']) : null,
                ...(array_key_exists('port', $row) ? ['port' => filled($row['port']) ? $row['port'] : null] : []),
            ] : $row, is_array($data['mac_addresses']) ? $data['mac_addresses'] : []), fn ($row) => ! is_array($row) || filled($row['address']) || filled($row['label']));
        }
        if (array_key_exists('identifiers', $data)) {
            $data['identifiers'] = array_map(fn ($v) => strtoupper(trim((string) $v)), array_filter($data['identifiers'] ?? [], filled(...))) ?: null;
        }
        if (array_key_exists('custom', $data)) {
            // Values of fields not given (archived, or for another type) are kept.
            $data['custom'] = CustomValues::merge($asset?->custom, $data['custom'] ?? null);
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    private function validate(?Asset $asset, array $data, bool $fromSeries): void
    {
        $tenant = app(Tenancy::class)->tenant();
        $creating = $asset === null;
        $organizationId = $asset?->organization_id ?? app(Tenancy::class)->organization()->getKey();
        $presence = fn (string $mode) => [...($creating ? [] : ['sometimes']), $tenant->assetFieldMode($mode) === 'required' ? 'required' : 'nullable'];
        $inClient = fn (string $model) => fn (string $attribute, mixed $value, \Closure $fail) => $value === null
            || $model::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($value)->exists()
            || $fail('Pick one of this client\'s.');
        $typeId = $data['asset_type_id'] ?? $asset?->asset_type_id;
        $typeKey = $typeId ? AssetType::whereKey($typeId)->value('key') : null;
        $locationId = array_key_exists('location_id', $data) ? $data['location_id'] : $asset?->location_id;

        $rules = [
            'asset_type_id' => [$creating ? 'required' : 'sometimes', 'integer'],
            'manufacturer_id' => [...$presence('manufacturer_id'), 'integer'],
            'model' => [...$presence('model'), 'string', 'max:255'],
            'serial_number' => [...$presence('serial_number'), 'string', 'max:255'],
            'asset_tag' => [...($creating ? [] : ['sometimes']), $tenant->assetFieldMode('asset_tag') === 'required' && ! ($creating && $fromSeries) ? 'required' : 'nullable',
                'string', 'max:100', Rule::unique('assets', 'asset_tag')->where('organization_id', $organizationId)->ignore($asset?->getKey())],
            'name' => [...$presence('name'), 'string', 'max:255'],
            'status_id' => ['sometimes', 'nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($asset) {
                // Only the available status and plain labels are set by hand; assigned and disposed have their own
                // actions.
                if ($value !== null && (int) $value !== (int) $asset?->status_id
                    && ! Status::active()->whereKey($value)->where(fn ($q) => $q->whereNull('role')->orWhere('role', 'available'))->exists()) {
                    $fail('Pick one of the listed statuses. Assigning and disposing have their own actions.');
                }
            }],
            'condition' => [...$presence('condition'), Rule::enum(AssetCondition::class)],
            'location_id' => [...$presence('location_id'), 'integer', $inClient(Location::class)],
            'room_id' => [...$presence('room'), 'integer', fn (string $attribute, mixed $value, \Closure $fail) => $value === null
                || Room::withoutGlobalScope(OrganizationScope::class)->whereKey($value)->where('location_id', $locationId)->exists()
                || $fail('Pick a room at the equipment\'s location.')],
            'department_id' => [...$presence('department_id'), 'integer', $inClient(Department::class)],
            'rack_units' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20'],
            'rack_depth' => ['sometimes', 'nullable', Rule::in(['full', 'half'])],
            'is_loaner' => ['sometimes', 'boolean'],
            'purchased_at' => [...$presence('purchased_at'), 'date'],
            'end_of_life_on' => ['sometimes', 'nullable', 'date'],
            'purchase_price' => [...$presence('purchase_price'), 'numeric', 'min:0'],
            'vendor_id' => [...$presence('vendor_id'), 'integer'],
            'warranty_contract_id' => [...$presence('warranty_contract_id'), 'integer'],
            'order_number' => [...$presence('order_number'), 'string', 'max:255'],
            'warranty_expires_at' => [...$presence('warranty_expires_at'), 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'cluster_id' => ['sometimes', 'nullable', 'integer'],
            'identifiers' => ['sometimes', 'nullable', 'array'],
            'identifiers.*' => ['string', 'max:60'],
            'specs' => ['sometimes', 'nullable', 'array'],
            'custom' => ['sometimes', 'nullable', 'array'],
        ];
        // A contract decides the purchase date, order number and warranty end, so they are not asked for.
        if (filled($data['warranty_contract_id'] ?? $asset?->warranty_contract_id)) {
            foreach (['purchased_at', 'order_number', 'warranty_expires_at'] as $decided) {
                $rules[$decided] = ['sometimes', 'nullable'];
            }
        }

        foreach (TypeSpecs::for($typeKey) as $key => $label) {
            $rules["specs.{$key}"] = match (true) {
                in_array($key, TypeSpecs::URLS, true) => ['nullable', 'url', 'max:255'],
                isset(TypeSpecs::CHOICES[$key]) => ['nullable', Rule::in(array_keys(TypeSpecs::CHOICES[$key]))],
                in_array($key, TypeSpecs::BOOLEANS, true) => ['nullable', 'boolean'],
                isset(TypeSpecs::NUMBERS[$key]) => ['nullable', 'numeric', 'min:'.TypeSpecs::NUMBERS[$key][0], 'max:'.TypeSpecs::NUMBERS[$key][1]],
                default => ['nullable', 'string', 'max:255'],
            };
        }

        $rules = [...$rules, ...$this->macRules($asset, $organizationId, $data)];

        $custom = $creating || array_key_exists('custom', $data) || array_key_exists('asset_type_id', $data);
        $rules = [...$rules, ...CustomValues::rules($custom ? AssetField::active()->forType($typeId)->get() : [])];
        // Required custom fields are checked against what the equipment will hold, given or kept.
        $validated = [...$data, 'custom' => $data['custom'] ?? ($creating ? null : $asset->custom)];
        if (array_key_exists('mac_address', $data)) {
            $validated['specs']['mac_address'] = $data['mac_address'];
        }

        Validator::make($validated, $rules, [], [
            'asset_type_id' => 'type', 'manufacturer_id' => 'make', 'status_id' => 'status', 'location_id' => 'location', 'room_id' => 'room',
            'department_id' => 'department', 'vendor_id' => 'vendor', 'warranty_contract_id' => 'warranty contract', 'cluster_id' => 'cluster',
        ])->validate();

        // A host's hypervisor and cluster, as they will be after the write.
        Hosts::check($asset, $organizationId, $typeKey, array_key_exists('specs', $data) ? $data['specs'] : $asset?->specs,
            array_key_exists('cluster_id', $data) ? $data['cluster_id'] : $asset?->cluster_id, array_key_exists('cluster_id', $data));
    }

    /**
     * Each address is a MAC, listed once, and on no other equipment of the client; a port is one of the equipment's own.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    private function macRules(?Asset $asset, int $organizationId, array $data): array
    {
        $seen = [];
        $address = function (string $attribute, mixed $value, \Closure $fail) use ($asset, $organizationId, &$seen) {
            $digits = is_string($value) ? MacAddress::digits($value) : null;
            $listed = str_starts_with($attribute, 'mac_addresses.');
            match (true) {
                $digits === null => $fail('The MAC address must be 12 hexadecimal digits, like AA:BB:CC:DD:EE:FF.'),
                $listed && isset($seen[$digits]) => $fail(MacAddress::format($digits).' is listed twice.'),
                ($other = $this->holder($asset, $organizationId, $digits)) !== null => $fail(MacAddress::format($digits).' is already on '.$other->networkName().'.'),
                default => null,
            };
            if ($listed && $digits !== null) {
                $seen[$digits] = true;
            }
        };

        $ports = $asset === null ? 0 : max((int) $asset->port_count, (int) $asset->ports()->max('number'));
        $port = fn (string $attribute, mixed $value, \Closure $fail) => (($n = filter_var($value, FILTER_VALIDATE_INT)) !== false && $n >= 1 && $n <= $ports)
            || $fail('Pick one of this equipment\'s ports.');

        return [
            'mac_addresses' => ['sometimes', 'array'],
            'mac_addresses.*' => ['array'],
            'mac_addresses.*.address' => ['required', $address],
            'mac_addresses.*.label' => ['nullable', 'string', 'max:60'],
            'mac_addresses.*.port' => ['nullable', $port],
            ...(array_key_exists('mac_address', $data) ? ['specs.mac_address' => [$address]] : []),
        ];
    }

    /**
     * Adds one MAC address to equipment as a company import restores it, disposed equipment included, checked as any
     * other address is.
     *
     * @param  array{address?: ?string, label?: ?string, port?: ?int}  $row  port is the equipment's port number
     *
     * @throws ValidationException when the address is not a MAC, the equipment has it, or other equipment of the client does
     */
    public function restoreMacAddress(?Actor $actor, Asset $asset, array $row): AssetMacAddress
    {
        Authorize::to($actor, 'assets.update');
        $held = $asset->macAddresses()->get()->map(fn (AssetMacAddress $mac) => ['id' => $mac->public_id, 'address' => $mac->address, 'label' => $mac->label])->all();
        $data = $this->normalize($asset, ['mac_addresses' => [...$held, ['address' => $row['address'] ?? null, 'label' => $row['label'] ?? null, 'port' => $row['port'] ?? null]]]);
        Validator::make($data, $this->macRules($asset, $asset->organization_id, $data))->validate();

        return DB::transaction(function () use ($asset, $data) {
            $this->saveMacAddresses($asset, $data);

            return $asset->macAddresses()->get()->last();
        });
    }

    /** Other equipment of the client that has the address. */
    public function holder(?Asset $asset, int $organizationId, string $digits): ?Asset
    {
        $mac = AssetMacAddress::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->where('address', $digits)
            ->when($asset !== null, fn ($q) => $q->where('asset_id', '!=', $asset->getKey()))->first();

        return $mac?->asset;
    }

    /**
     * Makes the equipment's MAC addresses the list given: one named by its id is changed, the rest added, and those
     * not listed removed. A single address is added when the equipment does not have it. Any change marks the
     * equipment updated, unless it is disposed: disposed equipment never changes, and only an import restores its
     * addresses.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveMacAddresses(Asset $asset, array $data): void
    {
        $changed = false;
        if (array_key_exists('mac_addresses', $data)) {
            $held = $asset->macAddresses()->get()->keyBy('public_id');
            $kept = array_column($data['mac_addresses'], 'id');
            $gone = $held->reject(fn (AssetMacAddress $mac) => in_array($mac->public_id, $kept, true));
            $gone->each->delete();
            $changed = $gone->isNotEmpty();
            // Each changing address is set aside first, so addresses swapped or moved between rows never meet in the
            // unique index; the model keeps its old address, so its entry still reads old to new.
            foreach ($data['mac_addresses'] as $row) {
                $mac = $held->get((string) $row['id']);
                if ($mac !== null && $mac->address !== MacAddress::digits($row['address'])) {
                    AssetMacAddress::withoutGlobalScope(OrganizationScope::class)->whereKey($mac->getKey())->toBase()->update(['address' => sprintf('~%011d', $mac->getKey())]);
                }
            }
            foreach ($data['mac_addresses'] as $row) {
                $mac = $held->get((string) $row['id']) ?? (new AssetMacAddress)->forceFill(['asset_id' => $asset->getKey(), 'organization_id' => $asset->organization_id]);
                $mac->fill(['address' => MacAddress::digits($row['address']), 'label' => $row['label']]);
                if (array_key_exists('port', $row)) {
                    // A port nobody described gets its row, so the address can point at it.
                    $mac->port_id = $row['port'] === null ? null : $asset->ports()->firstOrCreate(['number' => (int) $row['port']])->getKey();
                }
                if ($mac->isDirty()) {
                    $mac->save();
                    $changed = true;
                }
            }
        }

        if (filled($data['mac_address'] ?? null) && ! $asset->macAddresses()->where('address', $digits = MacAddress::digits($data['mac_address']))->exists()) {
            (new AssetMacAddress)->forceFill(['asset_id' => $asset->getKey(), 'organization_id' => $asset->organization_id, 'address' => $digits])->save();
            $changed = true;
        }

        if ($changed && ! $asset->isDisposed()) {
            $asset->touch();
        }
    }

    /** @param  array<string, mixed>  $data */
    private function persist(?Actor $actor, ?Asset $asset, array $data, ?AssetTagSeries $series, ?DeviceModel $entry, ?Employee $assignTo): Asset
    {
        $tags = app(TagAllocator::class);
        $macs = Arr::only($data, ['mac_addresses', 'mac_address']);
        $data = Arr::except($data, ['mac_addresses', 'mac_address']);

        if (filled($data['asset_tag'] ?? null)) {
            if ($asset === null || $data['asset_tag'] !== $asset->asset_tag) {
                $data['asset_tag_series_id'] = $tags->seriesFor($data['asset_tag'])?->getKey();
            }
        } elseif ($series !== null) {
            // A new piece of equipment, or one retagged from a series: the series' next tag, replacing any it had.
            $data['asset_tag'] = $tags->next($series);
            $data['asset_tag_series_id'] = $series->getKey();
        }

        if ($asset !== null) {
            // Status and location changes are custody changes: they close the current holding with a snapshot and
            // open a new one.
            $moves = array_key_exists('status_id', $data) && $data['status_id'] !== null && (int) $data['status_id'] !== (int) $asset->status_id
                ? ['status_id' => (int) $data['status_id']] : [];
            $locationMoved = array_key_exists('location_id', $data) && (int) $data['location_id'] !== (int) $asset->location_id;
            $newLocation = $data['location_id'] ?? null;
            unset($data['status_id'], $data['location_id']);

            $asset->fill($data);
            if (array_key_exists('asset_tag_series_id', $data)) {
                $asset->asset_tag_series_id = $data['asset_tag_series_id'];
            }
            if ($asset->isDirty('asset_tag')) {
                // A new tag needs a new label: the printed one no longer matches.
                $asset->label_printed_at = null;
            }
            $asset->save();

            if ($moves !== [] || $locationMoved) {
                app(Custody::class)->move($asset, [...$moves, 'location_id' => $locationMoved ? ($newLocation ?: null) : $asset->location_id], $actor);
            }
        } else {
            app(CompanyLimits::class)->assertCanAddAsset(app(Tenancy::class)->tenant(), 'asset_type_id');
            $asset = new Asset($data);
            $asset->asset_tag_series_id = $data['asset_tag_series_id'] ?? null;
            $asset->save();
        }

        // The library entry stays tied only while the model still is that entry's, and only an entry the company
        // sees or the one already tied: another company's own entries never attach.
        $entry = $entry !== null && ((int) $entry->getKey() === (int) $asset->device_model_id || DeviceModel::visibleTo()->whereKey($entry->getKey())->exists())
            && ModelMatch::key((string) $asset->model) === ModelMatch::key($entry->model) ? $entry : null;
        $asset->forceFill(['device_model_id' => $entry?->getKey()])->save();
        if ($entry?->port_runs && ! $asset->port_count && in_array($asset->type?->key, self::RACK_MOUNT, true)) {
            app(PortLayout::class)->apply($asset, $entry->port_runs);
        }

        if (array_key_exists('cluster_id', $data)) {
            Hosts::adopt($asset);
        }
        $this->saveMacAddresses($asset, $macs);

        if ($assignTo !== null) {
            app(Custody::class)->assign($asset, $assignTo, $actor);
        }

        return $asset;
    }
}
