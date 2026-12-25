<?php

namespace App\Console\Commands;

use App\Install\ConnectDatabase;
use App\Install\InstallRecord;
use App\Install\InstallState;
use App\Install\InstallStepFailed;
use App\Install\InstallSteps;
use App\Support\OutboundFailure;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/** Run it before checking the seal: a configured database that is not migrated yet reads as sealed. */
class TekStacksConnectDatabase extends Command
{
    protected $signature = 'tekstacks:connect-database';

    protected $description = 'Run the installer\'s database step on the configured database, while the install is not sealed and it is not set up';

    /** The SQLSTATE of a table that does not exist. */
    private const NO_TABLE = '42S02';

    public function handle(InstallState $state, InstallSteps $steps, ConnectDatabase $connect): int
    {
        if (! $state->configured()) {
            return self::SUCCESS;
        }

        $settings = (array) config('database.connections.'.config('database.default'));

        // Only a database that answers and has no install_state table yet may be new. Any other failure could be a
        // live install's outage, which must never be migrated or written over.
        try {
            if (InstallRecord::query()->whereNotNull('sealed_at')->exists()) {
                return self::SUCCESS;
            }
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== self::NO_TABLE) {
                OutboundFailure::log('Database connection failed', $e, ['host' => $settings['host'] ?? null, 'port' => (int) ($settings['port'] ?? 0)], [$settings['password'] ?? null]);
                $this->error("Could not reach a database server at {$settings['host']}:{$settings['port']}, so the database was not set up. Restart the app once it is running.");

                return self::FAILURE;
            }
        }

        if ($steps->databaseDone()) {
            return self::SUCCESS;
        }

        try {
            $connect([
                'host' => $settings['host'] ?? null,
                'port' => $settings['port'] ?? null,
                'database' => $settings['database'] ?? null,
                'username' => $settings['username'] ?? null,
                'password' => $settings['password'] ?? null,
            ]);
        } catch (InstallStepFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (ValidationException $e) {
            $this->error('The database settings in .env are not valid: '.implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }

        $this->info("Set up the database {$settings['database']} on {$settings['host']}:{$settings['port']}.");

        return self::SUCCESS;
    }
}
