<?php

/*
 * Caps a company export archive or a spreadsheet must stay under before an import writes any of it. The manifest's hash
 * does not lift them, since anyone can recompute it.
 */
return [

    'archive_bytes' => (int) env('IMPORT_MAX_ARCHIVE_BYTES', 500 * 1024 ** 2),

    'expanded_bytes' => (int) env('IMPORT_MAX_EXPANDED_BYTES', 2 * 1024 ** 3),

    'files' => (int) env('IMPORT_MAX_FILES', 20_000),

    'file_bytes' => (int) env('IMPORT_MAX_FILE_BYTES', 250 * 1024 ** 2),

    'ratio' => (int) env('IMPORT_MAX_RATIO', 100),

    'manifest_bytes' => (int) env('IMPORT_MAX_MANIFEST_BYTES', 4 * 1024 ** 2),

    // Counted across every table.
    'refused_rows' => (int) env('IMPORT_MAX_REFUSED_ROWS', 100),

    // Rows the manifest may list for one table, unless the table has a cap of its own.
    'rows' => [
        'default' => (int) env('IMPORT_MAX_ROWS', 250_000),
        'tables' => [],
    ],

    // Data rows a spreadsheet import reads from one file; a file with more is refused whole.
    'spreadsheet_rows' => [
        'employees' => (int) env('IMPORT_MAX_EMPLOYEE_ROWS', 10_000),
        'device_models' => (int) env('IMPORT_MAX_DEVICE_MODEL_ROWS', 10_000),
        'locations' => (int) env('IMPORT_MAX_LOCATION_ROWS', 10_000),
        'assets' => (int) env('IMPORT_MAX_EQUIPMENT_ROWS', 10_000),
        'software' => (int) env('IMPORT_MAX_SOFTWARE_ROWS', 10_000),
        'services' => (int) env('IMPORT_MAX_SERVICE_ROWS', 10_000),
        'clusters' => (int) env('IMPORT_MAX_CLUSTER_ROWS', 10_000),
        'links' => (int) env('IMPORT_MAX_LINK_ROWS', 10_000),
        'accessories' => (int) env('IMPORT_MAX_ACCESSORY_ROWS', 10_000),
        'vlans' => (int) env('IMPORT_MAX_VLAN_ROWS', 10_000),
        'subnets' => (int) env('IMPORT_MAX_SUBNET_ROWS', 10_000),
        'ip_addresses' => (int) env('IMPORT_MAX_IP_ADDRESS_ROWS', 10_000),
        'racks' => (int) env('IMPORT_MAX_RACK_ROWS', 10_000),
        'circuits' => (int) env('IMPORT_MAX_CIRCUIT_ROWS', 10_000),
        'virtual_machines' => (int) env('IMPORT_MAX_VIRTUAL_MACHINE_ROWS', 10_000),
        'vendors' => (int) env('IMPORT_MAX_VENDOR_ROWS', 10_000),
        'licenses' => (int) env('IMPORT_MAX_LICENSE_ROWS', 10_000),
        'license_seats' => (int) env('IMPORT_MAX_LICENSE_SEAT_ROWS', 10_000),
        'connections' => (int) env('IMPORT_MAX_CABLE_ROWS', 10_000),
        'asset_types' => (int) env('IMPORT_MAX_TYPE_ROWS', 10_000),
        'manufacturers' => (int) env('IMPORT_MAX_MAKE_ROWS', 10_000),
        'asset_statuses' => (int) env('IMPORT_MAX_STATUS_ROWS', 10_000),
        'departments' => (int) env('IMPORT_MAX_DEPARTMENT_ROWS', 10_000),
    ],

];
