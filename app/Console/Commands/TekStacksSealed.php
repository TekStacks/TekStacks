<?php

namespace App\Console\Commands;

use App\Install\InstallRecord;
use App\Install\InstallState;
use Illuminate\Console\Command;
use Throwable;

/**
 * Without --strict, a configured database that cannot be read counts as sealed. With it, only a seal read from the
 * database exits 0.
 */
class TekStacksSealed extends Command
{
    protected $signature = 'tekstacks:sealed
        {--strict : Exit 0 only when the seal is read from the database, never when a database that cannot be read is assumed sealed}';

    protected $description = 'Exit 0 when TekStacks is installed (sealed), 1 when the installer is still open';

    public function handle(InstallState $state): int
    {
        if (! $this->option('strict')) {
            return $state->sealed() ? self::SUCCESS : self::FAILURE;
        }

        try {
            return InstallRecord::query()->whereNotNull('sealed_at')->exists() ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            return self::FAILURE;
        }
    }
}
