<?php

use App\Audit\Activity;

return [

    'enabled' => env('ACTIVITY_LOGGER_ENABLED', true),

    // The audit log is kept forever: with null here, activitylog:clean refuses to run.
    'delete_records_older_than_days' => null,

    'default_log_name' => 'default',

    'default_auth_driver' => null,

    'subject_returns_soft_deleted_models' => false,

    'activity_model' => Activity::class,

    'table_name' => env('ACTIVITY_LOGGER_TABLE_NAME', 'activity_log'),

    'database_connection' => env('ACTIVITY_LOGGER_DB_CONNECTION'),
];
