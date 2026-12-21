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
        'people' => (int) env('IMPORT_MAX_PEOPLE_ROWS', 10_000),
        'device_models' => (int) env('IMPORT_MAX_DEVICE_MODEL_ROWS', 10_000),
    ],

];
