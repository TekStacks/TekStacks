<?php

namespace App\Imports;

use App\Assets\FieldKind;
use App\Auth\Actor;
use App\Catalog\CustomValues;
use App\Catalog\DeviceFields;
use App\Features\Feature;
use App\Models\AssetField;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The record types a source can propose, each by its table: its name, the fields rows are matched on in order (from a
 * file, and from other sources when they differ) and those an importer may pick instead, the fields a row may carry with their labels, other headers a file may use for a
 * field, the rules each row is checked against before it becomes an incoming update, the class reading and
 * resolving fields a record does not hold as text, values a new record takes when a row does not give them, the fields only a new record needs (`new`), the
 * fields several columns of a file may go to, each with a label (`several`), and what its custom fields apply to (null when it has none). A type whose keys are matched together names them in `keys_label`. A
 * source other than a file matches only records holding the row's value for each `sync_same` field it carries (a
 * service's kind), and tells records sharing a key apart by its `sync_ties`: the first of those fields the row carries
 * that some of them hold, then the next, taking the first left that no other row of the sync took, once every row
 * holding all its ties has taken its record (a certificate by its expiry). A type
 * that is `add_only` has its records added and never changed, and the fields a type names `secret` wait encrypted and
 * are shown as Hidden. A type with `view` permissions is seen, uploaded, applied and rejected only by someone holding one
 * of them; a list is open to anyone who reviews. A type with a `feature` is seen only by a company whose plan has it.
 * A type with an `ending` names the field that says a record has ended, the value a current record holds and the one
 * that ends it (a service canceled, a person left): a full sync proposes that value for a record it no longer sends.
 */
final class RecordTypes
{
    /** A list a row names its entries from, such as equipment's makes. */
    private const LIST = ['keys' => ['name'], 'match' => ['name'], 'fields' => ['name' => 'Name'], 'aliases' => [],
        'rules' => ['name' => ['required', 'string', 'max:60']], 'custom' => null];

    /** @var array<string, array{label: string, keys: list<string>, sync_keys?: list<string>, sync_same?: list<string>, sync_ties?: list<string>, keys_label?: string, match: list<string>, fields: array<string, string>, aliases: array<string, string>, rules: array<string, list<string>>, view?: list<string>, feature?: Feature, values?: class-string<IncomingEquipment|IncomingEmployees|IncomingDeviceModels|IncomingRecords>, joins?: array<string, list<string>>, defaults?: array<string, string>, new?: list<string>, several?: list<string>, undone?: array<string, string>, add_only?: bool, secret?: list<string>, ending?: array{0: string, 1: string, 2: string}, custom: ?string}> */
    private const TYPES = [
        'locations' => [
            'label' => 'Location',
            'keys' => ['name'],
            'match' => ['name'],
            'fields' => ['name' => 'Name', 'address_line1' => 'Street address', 'address_line2' => 'Address line 2', 'city' => 'City',
                'region' => 'State or region', 'postal_code' => 'Postal code', 'country' => 'Country', 'notes' => 'Notes'],
            'aliases' => ['address' => 'address_line1'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'address_line1' => ['nullable', 'string', 'max:255'],
                'address_line2' => ['nullable', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:120'],
                'region' => ['nullable', 'string', 'max:120'], 'postal_code' => ['nullable', 'string', 'max:20'],
                'country' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:65535']],
            // Whoever sees equipment or employees sees the sites they are at.
            'view' => ['assets.view', 'employees.view'],
            'custom' => 'location',
        ],
        'assets' => [
            'label' => 'Equipment',
            'keys' => ['serial_number', 'asset_tag'],
            'sync_keys' => ['serial_number', 'mac_address', 'name'],
            'match' => ['serial_number', 'asset_tag', 'name', 'mac_address'],
            'fields' => ['name' => 'Name', 'serial_number' => 'Serial number', 'asset_tag' => 'Asset tag', 'type' => 'Type', 'make' => 'Make',
                'model' => 'Model', 'status' => 'Status', 'location' => 'Location', 'department' => 'Department', 'assigned_to' => 'Assigned to', 'mac_address' => 'MAC address',
                'order_number' => 'Order number', 'notes' => 'Notes'],
            'aliases' => ['serial' => 'serial_number', 'tag' => 'asset_tag', 'manufacturer' => 'make', 'asset type' => 'type', 'mac' => 'mac_address', 'assignee' => 'assigned_to'],
            'rules' => ['name' => ['nullable', 'string', 'max:255'], 'serial_number' => ['nullable', 'string', 'max:255'],
                'asset_tag' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'string', 'max:60'], 'make' => ['nullable', 'string', 'max:60'],
                'model' => ['nullable', 'string', 'max:255'], 'status' => ['nullable', 'string', 'max:60'], 'location' => ['nullable', 'string', 'max:120'],
                'department' => ['nullable', 'string', 'max:120'], 'assigned_to' => ['nullable', 'email', 'max:255'], 'mac_address' => ['nullable', 'string'], 'order_number' => ['nullable', 'string', 'max:255'],
                'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['assets.view'],
            'values' => IncomingEquipment::class,
            'new' => ['type'],
            'several' => ['mac_address'],
            'custom' => 'equipment',
        ],
        'employees' => [
            'label' => 'Employee',
            'keys' => ['email'],
            'match' => ['email', 'name'],
            'fields' => ['name' => 'Name', 'email' => 'Email', 'location' => 'Location', 'department' => 'Department', 'job_title' => 'Job title',
                'phone' => 'Desk phone', 'mobile' => 'Mobile', 'extension' => 'Extension', 'first_name' => 'First name', 'last_name' => 'Last name'],
            'aliases' => ['full name' => 'name', 'e-mail' => 'email', 'title' => 'job_title', 'office phone' => 'phone', 'telephone' => 'phone',
                'mobile phone' => 'mobile', 'cell' => 'mobile', 'ext' => 'extension'],
            'rules' => ['name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'location' => ['nullable', 'string', 'max:120'],
                'department' => ['nullable', 'string', 'max:120'], 'job_title' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
                'mobile' => ['nullable', 'string', 'max:40'], 'extension' => ['nullable', 'string', 'max:20']],
            'view' => ['employees.view'],
            'values' => IncomingEmployees::class,
            'ending' => ['account_enabled', '1', '0'],
            // A row's name is joined from these when it has none.
            'joins' => ['name' => ['first_name', 'last_name']],
            'custom' => null,
        ],
        'device_models' => [
            'label' => 'Device model',
            'keys' => ['model'],
            'keys_label' => 'Make and model',
            'match' => [],
            'fields' => ['make' => 'Make', 'model' => 'Model', 'type_key' => 'Type', 'part_number' => 'Part number', 'u_height' => 'Rack height',
                'typical_draw_w' => 'Typical draw (W)', 'max_draw_w' => 'Max draw (W)', 'poe_budget_w' => 'PoE budget (W)', 'datasheet_url' => 'Datasheet'],
            'aliases' => ['manufacturer' => 'make', 'maker' => 'make', 'part' => 'part_number', 'rack_height' => 'u_height', 'height' => 'u_height',
                'typical draw' => 'typical_draw_w', 'typical_draw' => 'typical_draw_w', 'max draw' => 'max_draw_w', 'max_draw' => 'max_draw_w',
                'poe budget' => 'poe_budget_w', 'poe_budget' => 'poe_budget_w', 'datasheet_url' => 'datasheet_url'],
            'rules' => ['make' => ['required', 'string', 'max:80'], 'model' => ['required', 'string', 'min:2', 'max:160', 'regex:'.DeviceFields::NAME_PATTERN],
                'type_key' => ['required', 'string'], 'part_number' => ['nullable', 'string', 'max:120', 'regex:'.DeviceFields::NAME_PATTERN],
                'u_height' => ['nullable', 'numeric', 'min:0', 'max:60', 'multiple_of:0.5'], 'typical_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'],
                'max_draw_w' => ['nullable', 'integer', 'min:0', 'max:20000'], 'poe_budget_w' => ['nullable', 'integer', 'min:0', 'max:10000'],
                'datasheet_url' => ['nullable', 'url:https', 'max:500']],
            'view' => ['assets.view'],
            'values' => IncomingDeviceModels::class,
            'custom' => null,
        ],
        'software' => [
            'label' => 'Software',
            'keys' => ['name'],
            'match' => ['name'],
            'fields' => ['name' => 'Name', 'publisher' => 'Publisher', 'category' => 'Category', 'notes' => 'Notes'],
            'aliases' => ['vendor' => 'publisher', 'manufacturer' => 'publisher'],
            'rules' => ['name' => ['required', 'string', 'max:255'], 'publisher' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string'],
                'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['licenses.view'],
            'feature' => Feature::Licenses,
            'values' => IncomingSoftware::class,
            'custom' => null,
        ],
        'services' => [
            'label' => 'Service',
            'keys' => ['name'],
            'sync_same' => ['kind'],
            'sync_ties' => ['expires_on'],
            'match' => ['name', 'account_number', 'reference'],
            'fields' => ['name' => 'Name', 'kind' => 'Kind', 'vendor' => 'Vendor', 'account_number' => 'Account number', 'reference' => 'Reference',
                'portal_url' => 'Managed at', 'cost' => 'Cost', 'term' => 'Term', 'purchased_on' => 'Purchased', 'expires_on' => 'Expires', 'status' => 'Status',
                'notes' => 'Notes'],
            'aliases' => ['type' => 'kind', 'provider' => 'vendor', 'account' => 'account_number', 'portal' => 'portal_url', 'url' => 'portal_url',
                'expires' => 'expires_on', 'expiry' => 'expires_on', 'renews' => 'expires_on', 'purchased' => 'purchased_on'],
            'rules' => ['name' => ['required', 'string', 'max:255'], 'kind' => ['nullable', 'string'], 'vendor' => ['nullable', 'string', 'max:120'],
                'account_number' => ['nullable', 'string', 'max:100'], 'reference' => ['nullable', 'string', 'max:100'], 'portal_url' => ['nullable', 'url', 'max:255'],
                'cost' => ['nullable', 'numeric', 'min:0'], 'term' => ['nullable', 'string'], 'purchased_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date'],
                'status' => ['nullable', 'string'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['services.view'],
            'feature' => Feature::Services,
            'values' => IncomingServices::class,
            'new' => ['kind'],
            'ending' => ['status', 'active', 'cancelled'],
            'custom' => null,
        ],
        'clusters' => [
            'label' => 'Cluster',
            'keys' => ['name'],
            'match' => ['name'],
            'fields' => ['name' => 'Name', 'platform' => 'Platform', 'location' => 'Location', 'management_url' => 'Management address', 'notes' => 'Notes'],
            'aliases' => ['hypervisor' => 'platform', 'site' => 'location', 'url' => 'management_url', 'management url' => 'management_url'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'platform' => ['nullable', 'string'], 'location' => ['nullable', 'string', 'max:120'],
                'management_url' => ['nullable', 'string', 'max:255', 'url:http,https'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'values' => IncomingClusters::class,
            'new' => ['platform'],
            'custom' => null,
        ],
        'links' => [
            'label' => 'Link',
            'keys' => ['name'],
            'match' => ['name', 'url'],
            'fields' => ['name' => 'Name', 'url' => 'Address', 'category' => 'Category', 'sign_in' => 'Sign in', 'sign_in_note' => 'Sign in note',
                'username' => 'Username', 'notes' => 'Notes'],
            'aliases' => ['link' => 'url', 'website' => 'url', 'user' => 'username', 'login' => 'username'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'url' => ['nullable', 'string', 'max:2048', 'url:http,https'], 'category' => ['nullable', 'string', 'max:60'],
                'sign_in' => ['nullable', 'string'], 'sign_in_note' => ['nullable', 'string', 'max:255'], 'username' => ['nullable', 'string', 'max:255'],
                'notes' => ['nullable', 'string', 'max:65535']],
            'values' => IncomingLinks::class,
            'new' => ['url'],
            'custom' => null,
        ],
        'vlans' => [
            'label' => 'VLAN',
            'keys' => ['number'],
            'keys_label' => 'Number and location',
            'match' => [],
            'fields' => ['number' => 'Number', 'name' => 'Name', 'location' => 'Location', 'description' => 'Description'],
            'aliases' => ['vlan' => 'number', 'vlan id' => 'number', 'id' => 'number', 'site' => 'location'],
            'rules' => ['number' => ['required', 'integer', 'between:1,4094'], 'name' => ['nullable', 'string', 'max:120'], 'location' => ['nullable', 'string', 'max:120'],
                'description' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingVlans::class,
            'new' => ['name'],
            'custom' => null,
        ],
        'subnets' => [
            'label' => 'Subnet',
            'keys' => ['network'],
            'keys_label' => 'Network and location',
            'match' => [],
            'fields' => ['network' => 'Network', 'name' => 'Name', 'location' => 'Location', 'gateway' => 'Gateway', 'dns_servers' => 'DNS servers',
                'dhcp_start' => 'DHCP pool from', 'dhcp_end' => 'DHCP pool to', 'description' => 'Description'],
            'aliases' => ['subnet' => 'network', 'cidr' => 'network', 'site' => 'location', 'dns' => 'dns_servers', 'dhcp start' => 'dhcp_start', 'dhcp end' => 'dhcp_end'],
            'rules' => ['network' => ['required', 'string', 'max:50'], 'name' => ['nullable', 'string', 'max:120'], 'location' => ['nullable', 'string', 'max:120'],
                'gateway' => ['nullable', 'string', 'max:45'], 'dns_servers' => ['nullable', 'string', 'max:255'], 'dhcp_start' => ['nullable', 'string', 'max:45'],
                'dhcp_end' => ['nullable', 'string', 'max:45'], 'description' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingSubnets::class,
            'new' => ['name'],
            'custom' => null,
        ],
        'ip_addresses' => [
            'label' => 'IP address',
            'keys' => ['address'],
            'keys_label' => 'Address and subnet',
            'match' => [],
            'fields' => ['address' => 'Address', 'subnet' => 'Subnet', 'location' => 'Location', 'kind' => 'Kind', 'holder' => 'Held by', 'hostname' => 'Hostname', 'note' => 'Note'],
            'aliases' => ['ip' => 'address', 'ip address' => 'address', 'network' => 'subnet', 'site' => 'location', 'type' => 'kind', 'host' => 'hostname', 'dns name' => 'hostname'],
            'rules' => ['address' => ['required', 'ip'], 'subnet' => ['nullable', 'string', 'max:50'], 'location' => ['nullable', 'string', 'max:120'], 'kind' => ['nullable', 'string'],
                'holder' => ['nullable', 'string', 'max:255'], 'hostname' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:255']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingIpAddresses::class,
            'defaults' => ['kind' => 'static'],
            'custom' => null,
        ],
        'racks' => [
            'label' => 'Rack',
            'keys' => ['name'],
            'keys_label' => 'Name and location',
            'match' => [],
            'fields' => ['name' => 'Name', 'location' => 'Location', 'type' => 'Type', 'height_u' => 'Height', 'usable_u' => 'Usable', 'numbering' => 'U 1 is at the',
                'depth_in' => 'Depth', 'notes' => 'Notes'],
            'aliases' => ['site' => 'location', 'height' => 'height_u', 'units' => 'height_u', 'usable' => 'usable_u', 'depth' => 'depth_in'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'location' => ['nullable', 'string', 'max:120'], 'type' => ['nullable', 'string'],
                'height_u' => ['nullable', 'integer', 'between:1,60'], 'usable_u' => ['nullable', 'integer', 'between:1,60'], 'numbering' => ['nullable', 'string'],
                'depth_in' => ['nullable', 'integer', 'between:1,60'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingRacks::class,
            'defaults' => ['type' => 'four_post', 'height_u' => '42', 'numbering' => 'bottom'],
            'custom' => null,
        ],
        'circuits' => [
            'label' => 'Circuit',
            'keys' => ['circuit_id'],
            'match' => ['circuit_id'],
            'fields' => ['circuit_id' => 'Circuit ID', 'vendor' => 'Provider', 'kind' => 'Type', 'status' => 'Status', 'speed' => 'Speed', 'a_location' => 'From location',
                'z_location' => 'To location', 'owned' => 'Owned', 'internet_service' => 'Internet service', 'private_network' => 'Private network',
                'account_number' => 'Account number', 'support_phone' => 'Support phone', 'monthly_cost' => 'Monthly cost', 'planned_install_on' => 'Planned install',
                'installed_on' => 'Installed', 'disconnected_on' => 'Disconnected', 'notes' => 'Notes'],
            'undone' => ['billing_account_number' => 'Billing account number', 'internal_account_number' => 'Internal account number'],
            'aliases' => ['circuit' => 'circuit_id', 'circuit id' => 'circuit_id', 'carrier' => 'vendor', 'location' => 'a_location',
                'site' => 'a_location', 'from' => 'a_location', 'to' => 'z_location', 'a end location' => 'a_location', 'z end location' => 'z_location', 'account' => 'account_number', 'cost' => 'monthly_cost', 'installed on' => 'installed_on',
                'planned install date' => 'planned_install_on', 'disconnected on' => 'disconnected_on', 'disconnected date' => 'disconnected_on', 'we own it' => 'owned'],
            'rules' => ['circuit_id' => ['nullable', 'string', 'max:255'], 'vendor' => ['nullable', 'string', 'max:120'], 'kind' => ['nullable', 'string'],
                'status' => ['nullable', 'string'], 'speed' => ['nullable', 'string', 'max:60'], 'a_location' => ['nullable', 'string', 'max:120'],
                'z_location' => ['nullable', 'string', 'max:120'], 'account_number' => ['nullable', 'string', 'max:100'], 'support_phone' => ['nullable', 'string', 'max:50'],
                'owned' => ['nullable', 'string'], 'internet_service' => ['nullable', 'string'], 'private_network' => ['nullable', 'string', 'max:120'],
                'monthly_cost' => ['nullable', 'numeric', 'min:0'], 'planned_install_on' => ['nullable', 'date'], 'installed_on' => ['nullable', 'date'],
                'disconnected_on' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingCircuits::class,
            'new' => ['kind'],
            'custom' => null,
        ],
        'virtual_machines' => [
            'label' => 'Virtual machine',
            'keys' => ['name'],
            'match' => ['name', 'hostname'],
            'fields' => ['name' => 'Name', 'kind' => 'Kind', 'hostname' => 'Hostname', 'cluster' => 'Cluster', 'status' => 'Status', 'os' => 'Operating system',
                'os_version' => 'Version', 'vendor' => 'Vendor', 'vcpus' => 'vCPUs', 'memory_gb' => 'Memory (GB)', 'disks' => 'Disks', 'notes' => 'Notes'],
            'aliases' => ['vm' => 'name', 'host' => 'hostname', 'os version' => 'os_version', 'cpus' => 'vcpus', 'cpu' => 'vcpus', 'memory' => 'memory_gb', 'ram' => 'memory_gb'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'kind' => ['nullable', 'string'], 'hostname' => ['nullable', 'string', 'max:255'],
                'cluster' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'string'], 'os' => ['nullable', 'string', 'max:120'],
                'os_version' => ['nullable', 'string', 'max:60'], 'vendor' => ['nullable', 'string', 'max:120'], 'vcpus' => ['nullable', 'integer', 'min:1', 'max:4096'],
                'memory_gb' => ['nullable', 'numeric', 'min:0.01', 'max:1048576'], 'disks' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['network.view'],
            'values' => IncomingVirtualMachines::class,
            'new' => ['cluster'],
            'defaults' => ['kind' => 'vm', 'status' => 'active'],
            'custom' => 'virtual_machine',
        ],
        'licenses' => [
            'label' => 'License',
            'keys' => ['software'],
            'keys_label' => 'Software and name',
            'match' => [],
            'fields' => ['software' => 'Software', 'name' => 'Name', 'kind' => 'Seats go to', 'seats' => 'Seats', 'license_key' => 'Key or account', 'vendor' => 'Bought from',
                'order_number' => 'Order number', 'purchased_on' => 'Purchased', 'term' => 'Term', 'expires_on' => 'Expires or renews', 'cost' => 'Cost', 'status' => 'Status',
                'notes' => 'Notes'],
            'aliases' => ['product' => 'software', 'license' => 'name', 'license name' => 'name', 'key' => 'license_key', 'license key' => 'license_key',
                'product key' => 'license_key', 'supplier' => 'vendor', 'quantity' => 'seats', 'purchased' => 'purchased_on',
                'expires' => 'expires_on', 'renews' => 'expires_on', 'expiry' => 'expires_on'],
            'rules' => ['software' => ['required', 'string', 'max:255'], 'name' => ['nullable', 'string', 'max:255'], 'kind' => ['nullable', 'string'],
                'seats' => ['nullable', 'integer', 'min:1'], 'license_key' => ['nullable', 'string', 'max:5000'], 'vendor' => ['nullable', 'string', 'max:120'],
                'order_number' => ['nullable', 'string', 'max:100'], 'purchased_on' => ['nullable', 'date'], 'term' => ['nullable', 'string'], 'expires_on' => ['nullable', 'date'],
                'cost' => ['nullable', 'numeric', 'min:0'], 'status' => ['nullable', 'string'], 'notes' => ['nullable', 'string', 'max:65535']],
            'view' => ['licenses.view'],
            'feature' => Feature::Licenses,
            'values' => IncomingLicenses::class,
            'defaults' => ['kind' => 'user'],
            'secret' => ['license_key'],
            'custom' => null,
        ],
        'license_seats' => [
            'label' => 'License seat',
            'keys' => ['holder'],
            'keys_label' => 'License and holder',
            'match' => [],
            'fields' => ['software' => 'Software', 'license' => 'License', 'holder' => 'Held by', 'note' => 'Note'],
            'aliases' => ['product' => 'software', 'license name' => 'license', 'user' => 'holder', 'email' => 'holder', 'employee' => 'holder', 'assigned to' => 'holder',
                'device' => 'holder'],
            'rules' => ['software' => ['required', 'string', 'max:255'], 'license' => ['nullable', 'string', 'max:255'], 'holder' => ['required', 'string', 'max:255'],
                'note' => ['nullable', 'string', 'max:255']],
            'view' => ['licenses.view'],
            'feature' => Feature::Licenses,
            'values' => IncomingLicenseSeats::class,
            'add_only' => true,
            'custom' => null,
        ],
        'connections' => [
            'label' => 'Cable',
            'keys' => ['a_equipment'],
            'keys_label' => 'Both ends',
            'match' => [],
            'fields' => ['a_equipment' => 'A end', 'a_port' => 'A end port', 'z_equipment' => 'Z end', 'z_port' => 'Z end port', 'cable_type' => 'Cable type',
                'cable_color' => 'Color', 'cable_length' => 'Length', 'cable_length_unit' => 'Length unit', 'cable_label' => 'Label', 'note' => 'Note'],
            'aliases' => ['from' => 'a_equipment', 'from port' => 'a_port', 'to' => 'z_equipment', 'to port' => 'z_port', 'type' => 'cable_type', 'color' => 'cable_color',
                'length' => 'cable_length', 'unit' => 'cable_length_unit', 'label' => 'cable_label'],
            'rules' => ['a_equipment' => ['required', 'string', 'max:255'], 'a_port' => ['nullable', 'string', 'max:60'], 'z_equipment' => ['required', 'string', 'max:255'],
                'z_port' => ['nullable', 'string', 'max:60'], 'cable_type' => ['nullable', 'string'], 'cable_color' => ['nullable', 'string'],
                'cable_length' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'cable_length_unit' => ['nullable', 'string'], 'cable_label' => ['nullable', 'string', 'max:60'],
                'note' => ['nullable', 'string', 'max:255']],
            'view' => ['network.view'],
            'feature' => Feature::Network,
            'values' => IncomingConnections::class,
            'add_only' => true,
            'custom' => null,
        ],
        'vendors' => [
            'label' => 'Vendor',
            'keys' => ['name'],
            'match' => ['name', 'account_number'],
            'fields' => ['name' => 'Name', 'provides' => 'Provides', 'account_number' => 'Account number', 'website' => 'Website', 'address' => 'Address', 'notes' => 'Notes'],
            'aliases' => ['account' => 'account_number', 'url' => 'website'],
            'rules' => ['name' => ['required', 'string', 'max:120'], 'provides' => ['nullable', 'string', 'max:255'], 'account_number' => ['nullable', 'string', 'max:100'],
                'website' => ['nullable', 'url', 'max:255'], 'address' => ['nullable', 'string', 'max:65535'], 'notes' => ['nullable', 'string', 'max:65535']],
            // Whoever sees equipment or manages the lists sees the vendors.
            'view' => ['assets.view', 'catalog.manage'],
            'custom' => 'vendor',
        ],
        'accessories' => self::LIST + ['label' => 'Accessory'],
        'asset_types' => self::LIST + ['label' => 'Type'],
        'manufacturers' => self::LIST + ['label' => 'Make'],
        'asset_statuses' => self::LIST + ['label' => 'Status', 'defaults' => ['color' => '#6b7280']],
        'departments' => self::LIST + ['label' => 'Department'],
    ];

    /** @var array<string, Collection<int, AssetField>>|null the custom fields read while holdingFields() runs, by what they apply to */
    private static ?array $held = null;

    /**
     * Runs work on many rows with the company's custom fields read once.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function holdingFields(callable $work): mixed
    {
        self::$held = [];
        try {
            return $work();
        } finally {
            self::$held = null;
        }
    }

    /**
     * @return array{label: string, keys: list<string>, sync_keys?: list<string>, sync_same?: list<string>, sync_ties?: list<string>, keys_label?: string, match: list<string>, fields: array<string, string>, aliases: array<string, string>, rules: array<string, list<string>>, view?: list<string>, feature?: Feature, values?: class-string<IncomingEquipment|IncomingEmployees|IncomingDeviceModels|IncomingRecords>, defaults?: array<string, string>, new?: list<string>, several?: list<string>, add_only?: bool, secret?: list<string>, ending?: array{0: string, 1: string, 2: string}, custom: ?string}
     *
     * @throws InvalidArgumentException when the record type cannot be imported
     */
    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? throw new InvalidArgumentException("{$type} cannot be imported.");
    }

    /**
     * The ending status of the type as a person reads it ("Canceled"), or null when the type has none.
     *
     * @throws InvalidArgumentException when the record type cannot be imported
     */
    public static function ended(string $type): ?string
    {
        $types = self::get($type);
        if (! isset($types['ending'])) {
            return null;
        }
        [$field, , $value] = $types['ending'];
        $values = $types['values'] ?? null;

        return $values !== null && defined($values.'::CHOICES') ? ($values::CHOICES[$field][$value] ?? $value) : $value;
    }

    /**
     * The type's name as it reads mid sentence: lowercase ("device model"), except an acronym, which keeps its case
     * ("VLAN", "VLANs", "IP addresses").
     *
     * @throws InvalidArgumentException when the record type cannot be imported
     */
    public static function noun(string $type, bool $plural = false): string
    {
        $label = self::get($type)['label'];
        if ($label === Str::upper($label)) {
            return $plural ? "{$label}s" : $label;
        }

        return $plural ? Str::plural(self::midSentence($label)) : self::midSentence($label);
    }

    /** Words as they read mid sentence: each capitalized word lowercase, an acronym as it is ("Circuit ID" reads "circuit ID"). */
    public static function midSentence(string $words): string
    {
        return preg_replace_callback('/\b\p{Lu}\p{Ll}+\b/u', fn (array $word) => mb_strtolower($word[0]), $words);
    }

    /**
     * Whether the actor may see the type's records: never when the company's plan lacks the type's feature, else the
     * system always, anyone for a list, else one of its view permissions.
     */
    public static function viewable(?Actor $actor, string $type): bool
    {
        $definition = self::get($type);
        $view = $definition['view'] ?? [];
        if (isset($definition['feature']) && app(Tenancy::class)->initialized() && ! app(Tenancy::class)->tenant()->hasFeature($definition['feature'])) {
            return false;
        }

        return $actor === null || $view === [] || collect($view)->contains(fn (string $permission) => $actor->can($permission));
    }

    /** @return list<string> the record types the actor may see */
    public static function viewableBy(?Actor $actor): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn (string $type) => self::viewable($actor, $type)));
    }

    /**
     * The fields a row of the type may carry, by key with their labels: its own, then the company's current custom
     * fields for it, each keyed `custom.{key}`.
     *
     * @return array<string, string>
     */
    public static function fields(string $type): array
    {
        $definition = self::get($type);

        return [...$definition['fields'], ...self::customFields($definition['custom'])->mapWithKeys(fn (AssetField $field) => ["custom.{$field->key}" => $field->label])->all()];
    }

    /**
     * The fields an update of the type may name, by key with their labels: those of fields(), then those no row carries
     * and an undo brings back.
     *
     * @return array<string, string>
     */
    public static function updateFields(string $type): array
    {
        return [...self::fields($type), ...self::get($type)['undone'] ?? []];
    }

    /**
     * The rules for each field fields() names, with any its values class adds.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $type): array
    {
        $definition = self::get($type);
        $rules = $definition['rules'];
        foreach (isset($definition['values']) && method_exists($definition['values'], 'rules') ? $definition['values']::rules() : [] as $field => $more) {
            $rules[$field] = [...$rules[$field] ?? [], ...$more];
        }

        $custom = self::customFields($definition['custom']);
        // An Employee field holds an email here, and one that names nobody is left out rather than refused.
        $employees = $custom->where('kind', FieldKind::Employee)->mapWithKeys(fn (AssetField $field) => ["custom.{$field->key}" => ['nullable', 'string']])->all();

        return [...$rules, ...CustomValues::rules($custom), ...$employees];
    }

    /**
     * The fields every row of the type must have, custom fields aside as a row checks them only when it gives a value.
     *
     * @return list<string>
     */
    public static function required(string $type): array
    {
        $rules = self::rules($type);

        return array_values(array_filter(array_keys(self::get($type)['fields']), fn (string $field) => in_array('required', $rules[$field] ?? [], true)));
    }

    /**
     * Whether one value may be set for a field on every new record of an import: not a field records can be matched on, or
     * one such a field is joined from, as every row would then name the same record, nor a secret one.
     */
    public static function takesDefault(string $type, string $field): bool
    {
        $definition = self::get($type);
        $apart = [...$definition['keys'], ...$definition['match']];
        foreach (array_intersect_key($definition['joins'] ?? [], array_flip($apart)) as $parts) {
            $apart = [...$apart, ...$parts];
        }

        return array_key_exists($field, self::fields($type)) && ! in_array($field, $apart, true) && ! self::isSecret($type, $field);
    }

    /**
     * The fields one value may be set for on every new record of an import, or on many of its rows, by the actor: those
     * that take a default, less the Employee fields for someone who cannot see employees.
     *
     * @return array<string, string> the labels by field
     */
    public static function settable(?Actor $actor, string $type): array
    {
        $fields = array_filter(self::fields($type), fn (string $field) => self::takesDefault($type, $field), ARRAY_FILTER_USE_KEY);

        return array_diff_key($fields, EmployeeCells::of($type, $actor)->refused($fields));
    }

    /**
     * The values the actor picks from for a field, by what a row would carry: a yes or no or list custom field's, the
     * client's employees by email for an Employee field, those its values class offers, its choices by label, or the
     * names on its list that are not archived. Null for a field that is typed in, or whose list is empty.
     *
     * @return array<string, string>|null
     */
    public static function options(?Actor $actor, string $type, string $field): ?array
    {
        $definition = self::get($type);
        if (str_starts_with($field, 'custom.')) {
            $custom = self::customFields($definition['custom'])->firstWhere('key', substr($field, 7));

            return match ($custom?->kind) {
                FieldKind::Boolean => ['1' => 'Yes', '0' => 'No'],
                FieldKind::Select => array_combine($custom->options ?? [], $custom->options ?? []),
                FieldKind::Employee => EmployeeCells::of($type, $actor)->options(),
                default => null,
            };
        }
        $values = $definition['values'] ?? null;
        if ($values === null) {
            return null;
        }
        if (method_exists($values, 'options') && ($options = $values::options($field)) !== null) {
            return $options;
        }
        if (defined($values.'::CHOICES') && isset($values::CHOICES[$field])) {
            return $values::CHOICES[$field];
        }
        if (! defined($values.'::LISTS') || ! isset($values::LISTS[$field])) {
            return null;
        }
        $model = RecordWriters::MODELS[$values::LISTS[$field][0]];
        $query = $model::query();
        match (true) {
            method_exists($model, 'scopeOffered') => $query->offered(),
            method_exists($model, 'scopeActive') => $query->active(),
            default => $query,
        };

        return $query->orderBy('name')->pluck('name', 'name')->all() ?: null;
    }

    /** Whether a field holds a day. */
    public static function isDate(string $type, string $field): bool
    {
        $definition = self::get($type);
        if (str_starts_with($field, 'custom.')) {
            return self::customFields($definition['custom'])->firstWhere('key', substr($field, 7))?->kind === FieldKind::Date;
        }
        $values = $definition['values'] ?? null;

        return $values !== null && defined($values.'::DATES') && in_array($field, $values::DATES, true);
    }

    /**
     * The fields a row adding a record must have that a row updating one may leave out: those the type names `new`,
     * the required custom fields (an update keeps the stored value), and any its values class adds. A custom field of some
     * equipment types counts only when one of them is among those given.
     *
     * @param  list<string>  $equipmentTypes  the names of the types the rows are of
     * @return list<string>
     */
    public static function requiredForNew(string $type, array $equipmentTypes = []): array
    {
        $definition = self::get($type);
        $custom = array_diff(self::requiredCustom($type), self::ofOtherTypes($type, $equipmentTypes));
        $more = isset($definition['values']) && method_exists($definition['values'], 'requiredForNew') ? $definition['values']::requiredForNew() : [];

        return array_values(array_unique([...$definition['new'] ?? [], ...$custom, ...$more]));
    }

    /** @return list<string> the required custom fields of the type, those of some equipment types included */
    private static function requiredCustom(string $type): array
    {
        return array_keys(array_filter(CustomValues::rules(self::customFields(self::get($type)['custom'])), fn (array $rules) => in_array('required', $rules, true)));
    }

    /**
     * The custom fields equipment of one type must have.
     *
     * @return list<string>
     */
    public static function requiredOfType(string $equipmentType): array
    {
        return array_values(array_diff(self::requiredCustom('assets'), self::ofOtherTypes('assets', [$equipmentType])));
    }

    /**
     * The custom fields that only some equipment types have, each with the names of the types given that have it: an empty
     * list when none does.
     *
     * @param  list<string>  $equipmentTypes
     * @return array<string, list<string>>
     */
    public static function typesWith(string $type, array $equipmentTypes): array
    {
        if ($type !== 'assets') {
            return [];
        }
        $names = array_map(fn (string $name) => mb_strtolower(trim($name)), $equipmentTypes);

        return self::customFields('equipment')->loadMissing('types')->filter(fn (AssetField $field) => $field->types->isNotEmpty())
            ->mapWithKeys(fn (AssetField $field) => ["custom.{$field->key}" => $field->types->pluck('name')
                ->filter(fn (string $name) => in_array(mb_strtolower($name), $names, true))->sort()->values()->all()])->all();
    }

    /**
     * The custom fields kept to some equipment types, none of them among those given.
     *
     * @param  list<string>  $equipmentTypes
     * @return list<string>
     */
    public static function ofOtherTypes(string $type, array $equipmentTypes): array
    {
        return array_keys(self::typesWith($type, $equipmentTypes), [], true);
    }

    /**
     * The values set for every new record that a row takes: all but those of custom fields its equipment type does not have.
     *
     * @param  array<string, string>  $defaults  by field
     * @param  array<string, ?string>  $values  the row's values, by field
     * @return array<string, string>
     */
    public static function defaultsFor(string $type, array $defaults, array $values): array
    {
        $custom = array_filter(array_keys($defaults), fn (string $field) => str_starts_with($field, 'custom.'));

        return $custom === [] ? $defaults : array_diff_key($defaults, array_flip(self::ofOtherTypes($type, array_filter([$values['type'] ?? null]))));
    }

    /**
     * The fields() keys of the type's checkbox custom fields, which hold "1" for yes and "0" for no.
     *
     * @return list<string>
     */
    public static function checkboxes(string $type): array
    {
        return self::customFields(self::get($type)['custom'])->filter(fn (AssetField $field) => $field->kind === FieldKind::Boolean)
            ->map(fn (AssetField $field) => "custom.{$field->key}")->values()->all();
    }

    /**
     * The value a record holds now for one of its type's fields, as text the way a row gives it, or null when it has none.
     *
     * @param  list<string>  $checkboxes  what checkboxes() gives for the record type
     */
    public static function current(string $type, Model $record, string $field, array $checkboxes): ?string
    {
        if (str_starts_with($field, 'custom.')) {
            $value = $record->getAttribute('custom')[substr($field, 7)] ?? null;

            return match (true) {
                $value === null => null,
                in_array($field, $checkboxes, true) => $value ? '1' : '0',
                default => (string) $value,
            };
        }
        if (isset(self::get($type)['values'])) {
            return self::get($type)['values']::current($record, $field);
        }
        $value = $record->getAttribute($field);

        return $value === null ? null : (string) $value;
    }

    /** Whether two values of one of the type's fields, as text, say the same, the way its values class compares them. */
    public static function same(string $type, string $field, ?string $one, ?string $other): bool
    {
        if ($one === $other) {
            return true;
        }
        $values = self::get($type)['values'] ?? null;

        return $values !== null && $other !== null && $values::same($field, $one, $other);
    }

    /** Whether a change to one of the type's fields adds to what the record holds rather than replacing it. */
    public static function adds(string $type, string $field): bool
    {
        return in_array($field, self::get($type)['several'] ?? [], true);
    }

    /**
     * What a change to a field that adds() writes on top of the record's value, as phrases that read mid sentence, as its
     * values class words them, else "adds" the new value.
     *
     * @return list<string>
     */
    public static function additions(string $type, string $field, ?string $old, ?string $new): array
    {
        $values = self::get($type)['values'] ?? null;

        return $values !== null && method_exists($values, 'additions') ? $values::additions($old, $new) : ["adds {$new}"];
    }

    /** A cell of a column going to a field that takes several, with the column's label, as its values class writes it, else the cell followed by the label in parentheses. */
    public static function labeled(string $type, string $cell, ?string $label): string
    {
        $values = self::get($type)['values'] ?? null;

        return $values !== null && method_exists($values, 'labeled') ? $values::labeled($cell, $label) : $cell.($label === null ? '' : " ({$label})");
    }

    /** Whether a record's value for a field can be copied over a row's, as its values class says, else always. */
    public static function copyable(string $type, string $field, string $value): bool
    {
        $values = self::get($type)['values'] ?? null;

        return $values === null || ! method_exists($values, 'copyable') || $values::copyable($field, $value);
    }

    /**
     * A proposed value as a person reads it: Hidden for a secret field, Yes or No for a checkbox field, as its values class
     * shows it, else as is.
     *
     * @param  list<string>  $checkboxes  what checkboxes() gives for the value's record type
     */
    public static function shown(string $type, string $field, ?string $value, array $checkboxes): ?string
    {
        if ($value !== null && self::isSecret($type, $field)) {
            return 'Hidden';
        }
        if (in_array($field, $checkboxes, true) && in_array($value, ['0', '1'], true)) {
            return $value === '1' ? 'Yes' : 'No';
        }
        $values = self::get($type)['values'] ?? null;

        return $values !== null && method_exists($values, 'shown') ? $values::shown($field, $value) : $value;
    }

    /** Whether the type holds the field encrypted while it waits. */
    public static function isSecret(string $type, string $field): bool
    {
        return in_array($field, self::get($type)['secret'] ?? [], true);
    }

    /**
     * Proposed changes with the old and new value of each secret field encrypted, as an incoming update holds them.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $changes
     * @return array<string, array{old: ?string, new: ?string}>
     */
    public static function seal(string $type, array $changes): array
    {
        foreach (array_intersect_key($changes, array_flip(self::get($type)['secret'] ?? [])) as $field => $change) {
            $changes[$field] = array_map(fn (?string $value) => $value === null ? null : Crypt::encryptString($value), $change);
        }

        return $changes;
    }

    /**
     * Values by field with each secret field's value decrypted, for the write class or to compare with a row.
     *
     * @param  array<string, ?string>  $values
     * @return array<string, ?string>
     */
    public static function open(string $type, array $values): array
    {
        foreach (array_intersect_key($values, array_flip(self::get($type)['secret'] ?? [])) as $field => $value) {
            $values[$field] = $value === null ? null : Crypt::decryptString($value);
        }

        return $values;
    }

    /**
     * Proposed changes with each secret field's values read as Hidden, for the activity log.
     *
     * @param  array<string, array{old: ?string, new: ?string}>  $changes
     * @return array<string, array{old: ?string, new: ?string}>
     */
    public static function masked(string $type, array $changes): array
    {
        foreach (array_intersect_key($changes, array_flip(self::get($type)['secret'] ?? [])) as $field => $change) {
            $changes[$field] = array_map(fn (?string $value) => $value === null ? null : 'Hidden', $change);
        }

        return $changes;
    }

    /**
     * The company's current custom fields for what a type's `custom` names.
     *
     * @return Collection<int, AssetField>
     */
    public static function customFields(?string $appliesTo): Collection
    {
        if ($appliesTo === null) {
            return new Collection;
        }

        return self::$held === null ? CustomValues::fields($appliesTo) : (self::$held[$appliesTo] ??= CustomValues::fields($appliesTo));
    }
}
