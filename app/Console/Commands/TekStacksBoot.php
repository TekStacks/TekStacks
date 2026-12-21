<?php

namespace App\Console\Commands;

use App\Install\DowngradeCheck;
use App\Install\InstallState;
use App\Modules\CoreVersion;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;

class TekStacksBoot extends Command
{
    protected $signature = 'tekstacks:boot';

    protected $description = 'Before the app serves: back up and migrate when this code is newer than the database';

    public function handle(DowngradeCheck $check, InstallState $state, CoreVersion $core, Migrator $migrator): int
    {
        // Refused before the backup: a container restarting on an older image would otherwise back up on every start
        // and prune the good archives away.
        if (($refusal = $check->refusal()) !== null) {
            $this->components->error($refusal);

            return self::FAILURE;
        }

        if ($state->version() === $core->version && ! $this->pending($migrator)) {
            return self::SUCCESS;
        }

        if ($this->call('tekstacks:backup') !== self::SUCCESS) {
            $this->components->error('The backup failed, so the database was not migrated.');

            return self::FAILURE;
        }

        return $this->call('migrate', ['--force' => true]);
    }

    private function pending(Migrator $migrator): bool
    {
        if (! $migrator->repositoryExists()) {
            return true;
        }

        $files = $migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]);

        return array_diff(array_keys($files), $migrator->getRepository()->getRan()) !== [];
    }
}
