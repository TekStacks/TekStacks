<?php

namespace App\Install;

use App\Modules\CoreVersion;
use Illuminate\Support\Facades\Schema;

class DowngradeCheck
{
    public const OVERRIDE = 'allow-downgrade';

    public function __construct(private readonly InstallState $state, private readonly CoreVersion $core) {}

    /** @throws \Throwable */
    public function refusal(): ?string
    {
        if (! Schema::hasTable('install_state')) {
            return null;
        }

        $recorded = $this->state->version();
        $running = $this->core->version;

        if ($recorded === null || version_compare($running, $recorded, '>=')) {
            return null;
        }

        return "TekStacks {$running} is older than {$recorded}, the version that last migrated this database. Older code "
            ."on a newer database can break it or lose data, so update the code to {$recorded} or newer. To roll back on "
            .'purpose, run php artisan migrate --'.self::OVERRIDE.": it skips this check and records {$running} as the "
            .'database\'s version, so the queue starts again. If the newer release changed the database, restore a backup '
            ."taken on {$running} first.";
    }
}
