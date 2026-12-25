<?php

return [

    // The disk used when none is named: local, ftp, sftp or s3.
    'default' => env('FILESYSTEM_DISK', 'local'),

    // Where tekstacks:backup writes its archives: always a folder on this server, never a bucket, since each
    // archive holds APP_KEY and VAULT_KEY. The Docker stack points it at the backups folder TEKSTACKS_BACKUPS mounts.
    'backup_path' => env('BACKUP_PATH', storage_path('app/backups')),

    // Null until FILES_DISK is set: the installer asks where files go while it is.
    'files_disk' => env('FILES_DISK'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // Uploaded files, documentation attachments and company logos: private, served only through the app after a
        // permission check. On the server's disk until FILES_DISK=s3, then in the AWS_BUCKET bucket under attachments/.
        'attachments' => env('FILES_DISK', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_BUCKET_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT') ?: null,
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'root' => 'attachments',
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/attachments'),
            // Folders 0755 like the files' 0644: the cron or a deploy writes as the site's own user, and the web
            // server's user must still read them.
            'directory_visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // One object per piece of an upload, so the pieces meet up whichever server receives them.
        'chunks' => env('FILES_DISK', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_BUCKET_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT') ?: null,
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'root' => 'chunks',
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/chunks'),
            'throw' => false,
            'report' => false,
        ],

        // Company data exports, deleted after DataExport::KEEP_DAYS. Paths start exports/.
        'exports' => env('FILES_DISK', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_BUCKET_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT') ?: null,
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'throw' => false,
            'report' => false,
        ],

        // Spreadsheets waiting for their queued import, deleted when it ends.
        'imports' => env('FILES_DISK', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_BUCKET_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT') ?: null,
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'root' => 'imports',
            'visibility' => 'private',
            'throw' => true,
            'report' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/imports'),
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    // The symbolic links storage:link creates: link path => target.
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
