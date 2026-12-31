<?php

namespace App\Audit;

use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Circuit;
use App\Models\Cluster;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\Employee;
use App\Models\Lag;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\PowerCircuit;
use App\Models\PrivateNetwork;
use App\Models\Rack;
use App\Models\Room;
use App\Models\Service;
use App\Models\Status;
use App\Models\Subnet;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Models\Vlan;
use App\Models\WarrantyContract;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Carbon;

/**
 * An audit entry's changes as people read them: "Model: OptiPlex 7010 to OptiPlex 7020". Related records by name,
 * never by their integer key; dates as dates. Used by the Activity page and each piece of equipment's history.
 */
final class Changes
{
    /**
     * Foreign keys a change can name, shown by the record's name instead of its key. Packages add theirs to
     * NamedKeyRegistry.
     */
    private const NAMED_KEYS = [
        'location_id' => Location::class, 'department_id' => Department::class, 'status_id' => Status::class,
        'asset_type_id' => AssetType::class, 'manufacturer_id' => Manufacturer::class, 'vendor_id' => Vendor::class,
        'warranty_contract_id' => WarrantyContract::class, 'asset_tag_series_id' => AssetTagSeries::class,
        'employee_id' => Employee::class, 'organization_id' => Organization::class,
        'room_id' => Room::class, 'cluster_id' => Cluster::class, 'virtual_machine_id' => VirtualMachine::class,
        'device_model_id' => DeviceModel::class, 'rack_id' => Rack::class, 'subnet_id' => Subnet::class, 'vlan_id' => Vlan::class,
        'circuit_id' => Circuit::class, 'upstream_circuit_id' => Circuit::class, 'replaces_circuit_id' => Circuit::class, 'lag_id' => Lag::class, 'power_circuit_id' => PowerCircuit::class,
        'private_network_id' => PrivateNetwork::class,
        'manager_employee_id' => Employee::class, 'disposal_vendor_id' => Vendor::class, 'data_sanitized_by_user_id' => User::class,
        'asset_id' => Asset::class, 'a_asset_id' => Asset::class, 'z_asset_id' => Asset::class, 'host_asset_id' => Asset::class,
        'source_asset_id' => Asset::class, 'a_location_id' => Location::class, 'z_location_id' => Location::class,
        'user_id' => User::class, 'default_for_user_id' => User::class, 'invited_by_user_id' => User::class,
        'assigned_to_user_id' => User::class, 'completed_by_user_id' => User::class, 'created_by_user_id' => User::class,
        'dns_service_id' => Service::class,
    ];

    /**
     * One line per changed attribute of an update, or the entry's own properties for anything else.
     *
     * @param  array<string, string>  $labels  attribute => label, for names better than the column's
     * @return list<string>
     */
    public static function lines(Activity $entry, array $labels = []): array
    {
        // A phone hand off is where the action happened, never a task. The stored key stays task.
        if ($entry->log_name === 'phone_hand_off') {
            $labels += ['task' => 'On the phone'];
        }

        if ($entry->log_name === 'circuit') {
            $labels += ['kind' => 'Type', 'a_location_id' => 'From location', 'a_asset_id' => 'From equipment', 'z_location_id' => 'To location', 'z_asset_id' => 'To equipment',
                'replaces_circuit_id' => 'Replaces', 'planned_install_on' => 'Planned install', 'disconnected_on' => 'Disconnected'];
        }

        $new = $entry->properties['attributes'] ?? null;
        $old = $entry->properties['old'] ?? [];

        if (! is_array($new) || $entry->event !== 'updated') {
            return collect($entry->properties->except(['attributes', 'old']))
                ->map(fn ($v, $k) => self::label($k, $labels).': '.self::show($k, $v))->values()->all();
        }

        return collect($new)->flatMap(fn ($value, $key) => $key === 'custom' && $entry->log_name === 'location'
            ? self::customLines((array) ($old[$key] ?? []), (array) $value)
            : [self::label($key, $labels).': '.self::show($key, $old[$key] ?? null).' to '.self::show($key, $value)])
            ->values()->all();
    }

    /**
     * One line per custom field of a location that changed, by the field's label, with an employee by name.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<string>
     */
    private static function customLines(array $old, array $new): array
    {
        $changed = array_filter(array_keys($old + $new), fn (string $key) => ($old[$key] ?? null) !== ($new[$key] ?? null));

        return AssetField::for('location')->whereIn('key', $changed)->orderBy('sort')->orderBy('label')->get()
            ->map(fn (AssetField $field) => $field->label.': '.($field->display($old[$field->key] ?? null) ?? 'empty').' to '.($field->display($new[$field->key] ?? null) ?? 'empty'))
            ->all();
    }

    /** @param  array<string, string>  $labels */
    public static function label(string $key, array $labels = []): string
    {
        return $labels[$key] ?? ucfirst(str_replace('_', ' ', str_ends_with($key, '_id') ? substr($key, 0, -3) : $key));
    }

    /** A value as people read it: a related record by name, never by its integer key. */
    public static function show(string $key, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return 'empty';
        }
        if (isset(self::NAMED_KEYS[$key]) || $key === 'id' || str_ends_with($key, '_id')) {
            $model = self::NAMED_KEYS[$key] ?? app(NamedKeyRegistry::class)->model($key);
            if ($model === null) {
                return 'a linked record';   // a link this list does not name yet: never claim it was removed
            }
            $record = $model::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($value)->first();

            return match (true) {
                $record === null => 'a removed record',
                method_exists($record, 'displayName') => $record->displayName(),
                $record instanceof Circuit, $record instanceof DeviceModel, $record instanceof Subnet, $record instanceof Vlan => $record->label(),
                default => (string) ($record->getAttribute('name') ?? 'a linked record'),
            };
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}.*)?$/', $value)) {
            return Carbon::parse($value)->toFormattedDateString();
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }
}
