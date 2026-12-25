<?php

namespace App\Imports;

use App\Models\ImportMapping;
use Illuminate\Support\Str;

/**
 * The read only column mappings that ship for the standard CSV exports of Snipe-IT and IT Glue, offered beside a
 * company's saved mappings on an upload of their record type. Each names the field every column of its export goes
 * to, or null for a column left out; a column it does not name is guessed from its header.
 */
final class PresetMappings
{
    /** @var array<string, array{name: string, record_type: string, columns: array<string, string|list<?string>|null>}> a header an export repeats names a field for each time, in order */
    private const PRESETS = [
        // The Custom Asset Report and the asset list's export: the report writes the assignee's notes before the asset's own.
        'snipe-it-assets' => ['name' => 'Snipe-IT assets', 'record_type' => 'assets', 'columns' => [
            'ID' => null, 'Company' => null, 'Asset Tag' => 'asset_tag', 'Asset Name' => 'name', 'Manufacturer' => 'make', 'Model' => 'model',
            'Model No.' => null, 'Category' => 'type', 'Serial' => 'serial_number', 'Purchased' => null, 'Purchase Date' => null, 'Cost' => null,
            'Purchase Cost' => null, 'Order Number' => 'order_number', 'Supplier' => null, 'Location' => 'location', 'Default Location' => null,
            'Status' => 'status', 'Checked Out' => null, 'Checked Out To' => null, 'Username' => null, 'Email' => 'assigned_to', 'Department' => null,
            'Notes' => [null, 'notes'],
        ]],
        'snipe-it-users' => ['name' => 'Snipe-IT users', 'record_type' => 'employees', 'columns' => [
            'id' => null, 'Company' => null, 'Title' => 'job_title', 'Employee Number' => null, 'Name' => 'name', 'First Name' => null,
            'Last Name' => null, 'Username' => null, 'Email' => 'email', 'Phone' => 'phone', 'Manager' => null, 'Location' => 'location',
            'Department' => 'department', 'Notes' => null,
        ]],
        'it-glue-configurations' => ['name' => 'IT Glue configurations', 'record_type' => 'assets', 'columns' => [
            'id' => null, 'organization' => null, 'name' => 'name', 'configuration_type' => 'type', 'configuration_status' => 'status',
            'manufacturer' => 'make', 'model' => 'model', 'serial_number' => 'serial_number', 'asset_tag' => 'asset_tag', 'hostname' => null,
            'primary_ip' => null, 'mac_address' => 'mac_address', 'location' => 'location', 'contact' => null, 'operating_system' => null,
            'warranty_expires_at' => null, 'notes' => 'notes',
        ]],
        'it-glue-contacts' => ['name' => 'IT Glue contacts', 'record_type' => 'employees', 'columns' => [
            'id' => null, 'organization' => null, 'first_name' => 'first_name', 'last_name' => 'last_name', 'title' => 'job_title',
            'contact_type' => null, 'location' => 'location', 'primary_email' => 'email', 'primary_phone' => 'phone', 'notes' => null,
        ]],
        'it-glue-locations' => ['name' => 'IT Glue locations', 'record_type' => 'locations', 'columns' => [
            'id' => null, 'organization' => null, 'name' => 'name', 'primary' => null, 'address_1' => 'address_line1', 'address_2' => 'address_line2',
            'city' => 'city', 'region' => 'region', 'postal_code' => 'postal_code', 'country' => 'country', 'phone' => null, 'fax' => null,
            'notes' => 'notes',
        ]],
    ];

    /** The record types whose presets list Hudu as coming soon, not yet pickable. */
    private const COMING_SOON = ['assets', 'employees', 'locations'];

    /** The option value of the Hudu entry, which cannot be picked. */
    public const COMING_SOON_KEY = 'hudu';

    /** @return array<string, string> the entries for tools whose presets are not ready, by label, keyed by their option value */
    public static function comingSoon(string $recordType): array
    {
        return in_array($recordType, self::COMING_SOON, true) ? [self::COMING_SOON_KEY => 'Hudu, coming soon'] : [];
    }

    /** @return array<string, string> the presets for a record type, by name, keyed by their id */
    public static function options(string $recordType): array
    {
        return array_map(fn (array $preset) => $preset['name'], array_filter(self::PRESETS, fn (array $preset) => $preset['record_type'] === $recordType));
    }

    /**
     * The preset of a record type with the id, as an unsaved mapping for a file's headers, else null. When the file has
     * a repeated header fewer times than the preset knows, its columns take the preset's last fields for that header.
     *
     * @param  list<string>  $headers
     */
    public static function find(string $recordType, string $id, array $headers): ?ImportMapping
    {
        $preset = self::PRESETS[$id] ?? null;
        if ($preset === null || $preset['record_type'] !== $recordType) {
            return null;
        }
        $counts = array_count_values(array_map(Str::lower(...), $headers));

        $columns = [];
        foreach ($preset['columns'] as $header => $fields) {
            $header = Str::lower($header);
            $fields = is_array($fields) ? $fields : [$fields];
            foreach (array_slice($fields, max(0, count($fields) - ($counts[$header] ?? count($fields)))) as $field) {
                $columns[] = ['header' => $header, 'field' => $field];
            }
        }

        return (new ImportMapping)->forceFill(['record_type' => $recordType, 'name' => $preset['name'], 'columns' => $columns]);
    }
}
