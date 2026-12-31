<?php

namespace App\Imports;

/**
 * A CSV for a record type to fill in: a header row naming each of its fields by label, the company's custom fields for
 * it included, so an import maps every column without correction. With sample data it carries a few example rows too,
 * which a file import skips while they are left exactly as they are here.
 */
final class CsvTemplate
{
    /** The example rows of each record type, each by field. */
    private const SAMPLES = [
        'locations' => [
            ['name' => 'Example Head Office', 'address_line1' => '100 Example Street', 'address_line2' => 'Suite 200', 'city' => 'Springfield', 'region' => 'IL', 'postal_code' => '62701', 'country' => 'United States'],
            ['name' => 'Example Warehouse', 'address_line1' => '200 Sample Road', 'city' => 'Riverside', 'region' => 'CA', 'postal_code' => '92501', 'country' => 'United States'],
        ],
        'assets' => [
            ['name' => 'Example Laptop 01', 'serial_number' => 'EXAMPLE-SN-0001', 'asset_tag' => 'EXAMPLE-0001', 'type' => 'Laptop', 'make' => 'Dell', 'model' => 'Latitude 5450'],
            ['name' => 'Example Desktop 02', 'serial_number' => 'EXAMPLE-SN-0002', 'asset_tag' => 'EXAMPLE-0002', 'type' => 'Desktop', 'make' => 'HP', 'model' => 'EliteDesk 800'],
        ],
        'employees' => [
            ['name' => 'Jordan Example', 'email' => 'jordan.example@example.com', 'job_title' => 'Office manager', 'phone' => '555-0100', 'extension' => '100'],
            ['name' => 'Casey Sample', 'email' => 'casey.sample@example.com', 'job_title' => 'Technician', 'mobile' => '555-0101'],
        ],
        'device_models' => [
            ['make' => 'Ubiquiti', 'model' => 'Example EX-24', 'type_key' => 'switch', 'u_height' => '1', 'typical_draw_w' => '20'],
            ['make' => 'Ubiquiti', 'model' => 'Example EX-AP', 'type_key' => 'access_point', 'typical_draw_w' => '12'],
        ],
        'software' => [
            ['name' => 'Example Office Suite', 'publisher' => 'Example Software Co', 'category' => 'Productivity'],
            ['name' => 'Example Antivirus', 'publisher' => 'Example Security Co', 'category' => 'Security'],
        ],
        'licenses' => [
            ['software' => 'Example Office Suite', 'name' => 'Example business plan', 'kind' => 'Per employee', 'seats' => '10', 'term' => 'Year', 'expires_on' => '2027-12-31', 'cost' => '120.00', 'status' => 'Active'],
            ['software' => 'Example Antivirus', 'name' => 'Example endpoint plan', 'kind' => 'Per machine', 'seats' => '25', 'term' => 'Year', 'expires_on' => '2027-06-30', 'status' => 'Active'],
        ],
        'license_seats' => [
            ['software' => 'Example Office Suite', 'license' => 'Example business plan', 'holder' => 'jordan.example@example.com'],
            ['software' => 'Example Office Suite', 'license' => 'Example business plan', 'holder' => 'casey.sample@example.com'],
        ],
        'services' => [
            ['name' => 'example.org', 'kind' => 'Domain', 'vendor' => 'Example Registrar', 'term' => 'Year', 'cost' => '15.00', 'expires_on' => '2027-03-01', 'status' => 'Active'],
            ['name' => 'Example web hosting', 'kind' => 'Hosting', 'vendor' => 'Example Host', 'term' => 'Month', 'cost' => '25.00', 'status' => 'Active'],
        ],
        'clusters' => [
            ['name' => 'Example Production', 'platform' => 'Proxmox VE', 'management_url' => 'https://pve.example.com:8006'],
            ['name' => 'Example Lab', 'platform' => 'Microsoft Hyper-V'],
        ],
        'links' => [
            ['name' => 'Example Firewall', 'url' => 'https://firewall.example.com', 'category' => 'Network', 'sign_in' => 'Username', 'username' => 'admin'],
            ['name' => 'Example Wiki', 'url' => 'https://wiki.example.com', 'category' => 'Documentation', 'sign_in' => 'Single sign on'],
        ],
        'vlans' => [
            ['number' => '10', 'name' => 'Example data'],
            ['number' => '20', 'name' => 'Example voice'],
        ],
        'subnets' => [
            ['network' => '10.0.10.0/24', 'name' => 'Example data', 'gateway' => '10.0.10.1', 'dns_servers' => '10.0.10.1', 'dhcp_start' => '10.0.10.100', 'dhcp_end' => '10.0.10.200'],
            ['network' => '10.0.20.0/24', 'name' => 'Example voice', 'gateway' => '10.0.20.1'],
        ],
        'ip_addresses' => [
            ['address' => '10.0.10.10', 'subnet' => '10.0.10.0/24', 'kind' => 'Static', 'hostname' => 'example-printer', 'note' => 'Example printer'],
            ['address' => '10.0.10.11', 'subnet' => '10.0.10.0/24', 'kind' => 'Reserved', 'hostname' => 'example-nas', 'note' => 'Example file server'],
        ],
        'racks' => [
            ['name' => 'Example Rack A', 'type' => '4-post open frame', 'height_u' => '42', 'numbering' => 'Bottom'],
            ['name' => 'Example Rack B', 'type' => 'Enclosed cabinet', 'height_u' => '24', 'numbering' => 'Bottom'],
        ],
        'circuits' => [
            ['circuit_id' => 'EXAMPLE-CKT-0001', 'vendor' => 'Example Telecom', 'kind' => 'Internet', 'status' => 'Active', 'speed' => '1 Gbps', 'a_location' => 'Example Head Office', 'internet_service' => 'Dedicated (DIA)', 'owned' => 'No', 'monthly_cost' => '250.00'],
            ['circuit_id' => 'EXAMPLE-CKT-0002', 'kind' => 'Point to point', 'status' => 'Planned', 'speed' => '500 Mbps', 'a_location' => 'Example Head Office', 'z_location' => 'Example Warehouse', 'owned' => 'Yes', 'planned_install_on' => '2027-03-01'],
        ],
        'connections' => [
            ['a_equipment' => 'Example Switch 01', 'a_port' => 'Gi1/0/1', 'z_equipment' => 'Example Server 01', 'z_port' => 'eth0', 'cable_type' => 'Cat6', 'cable_color' => 'Blue', 'cable_length' => '2', 'cable_length_unit' => 'm', 'cable_label' => 'EX-001'],
            ['a_equipment' => 'Example Switch 01', 'a_port' => 'Gi1/0/2', 'z_equipment' => 'Example Server 02', 'z_port' => 'eth0', 'cable_type' => 'Cat6A', 'cable_color' => 'Yellow', 'cable_length' => '3', 'cable_length_unit' => 'm', 'cable_label' => 'EX-002'],
        ],
        'virtual_machines' => [
            ['name' => 'Example Web 01', 'kind' => 'Virtual machine', 'hostname' => 'web01.example.com', 'cluster' => 'Example Production', 'status' => 'Active', 'os' => 'Debian', 'os_version' => '12', 'vcpus' => '2', 'memory_gb' => '4', 'disks' => '40 GB'],
            ['name' => 'Example Database 01', 'kind' => 'Virtual machine', 'hostname' => 'db01.example.com', 'cluster' => 'Example Production', 'status' => 'Active', 'os' => 'Ubuntu', 'os_version' => '24.04', 'vcpus' => '4', 'memory_gb' => '16', 'disks' => '200 GB'],
        ],
        'vendors' => [
            ['name' => 'Example Supplies Inc', 'provides' => 'Printers and toner', 'account_number' => 'EX-1001', 'website' => 'https://supplies.example.com'],
            ['name' => 'Example Telecom', 'provides' => 'Internet', 'account_number' => 'EX-2002', 'website' => 'https://telecom.example.com'],
        ],
        'accessories' => [['name' => 'Example docking station'], ['name' => 'Example USB-C charger']],
        'asset_types' => [['name' => 'Example tablet'], ['name' => 'Example kiosk']],
        'manufacturers' => [['name' => 'Example Devices Co'], ['name' => 'Example Hardware Co']],
        'asset_statuses' => [['name' => 'Example in repair'], ['name' => 'Example on loan']],
        'departments' => [['name' => 'Example Finance'], ['name' => 'Example Operations']],
    ];

    /** The template's contents: the header row, then the example rows when $samples is true. */
    public static function csv(string $recordType, bool $samples): string
    {
        $fields = RecordTypes::fields($recordType);
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, array_values($fields), escape: '');
        foreach ($samples ? self::samples($recordType) : [] as $sample) {
            fputcsv($handle, array_map(fn (string $field) => $sample[$field] ?? '', array_keys($fields)), escape: '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * The record type's example rows, each by field.
     *
     * @return list<array<string, string>>
     */
    public static function samples(string $recordType): array
    {
        return self::SAMPLES[$recordType] ?? [];
    }

    /**
     * Whether a row's values, by field with blank cells left out, say what one of the type's example rows says: the same
     * fields, each equal to the example's, numbers compared as numbers, or the same as the import reads it (a day however
     * it is written, a list entry in any letter case).
     *
     * @param  array<string, mixed>  $values
     */
    public static function isSample(string $recordType, array $values): bool
    {
        $class = RecordTypes::get($recordType)['values'] ?? null;
        foreach (self::samples($recordType) as $sample) {
            if (array_diff_key($values, $sample) !== [] || array_diff_key($sample, $values) !== []) {
                continue;
            }
            $same = true;
            foreach ($sample as $field => $example) {
                $value = $values[$field];
                if (! ($value == $example || ($class !== null && is_string($value) && $class::same($field, $example, $value)))) {
                    $same = false;
                    break;
                }
            }
            if ($same) {
                return true;
            }
        }

        return false;
    }
}
