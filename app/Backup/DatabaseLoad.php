<?php

namespace App\Backup;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * The load step of tekstacks:restore, the other half of DatabaseDump: replaces the default connection's database with
 * a dump. Needs only the database client and the app's own database login, never server settings.
 */
class DatabaseLoad
{
    /**
     * Drops every table in the database and loads the gzip compressed dump into it. Then drops every trigger, stored
     * procedure, stored function and event in the database, stops the event instances still running by ending every
     * other connection to it, drops every view, empties the queue tables (jobs, job_batches, failed_jobs) and the cache
     * tables (cache, cache_locks), making any the dump left out, and drops and recreates the sessions table (so everyone
     * signs in again). Other tables the dump does not hold are gone afterwards, so a migration a newer install has run
     * is run again by the migrate that follows.
     *
     * @throws RuntimeException When the database is not MariaDB or MySQL, or the client fails.
     */
    public function from(string $dump): void
    {
        $db = DatabaseDump::connection();
        // Found before anything is dropped, so a client that cannot be kept to SQL leaves the database as it was.
        [$tool, $sandbox] = $this->client();
        $credentials = DatabaseDump::credentials($db);

        try {
            Schema::dropAllViews();
            Schema::dropAllTables();

            (new Process(['bash', '-o', 'pipefail', '-c', sprintf('gzip -dc %s | %s --defaults-extra-file=%s %s --default-character-set=utf8mb4 %s',
                escapeshellarg($dump), escapeshellarg($tool), escapeshellarg($credentials), $sandbox, escapeshellarg($db['database']))]))
                ->setTimeout(3600)->mustRun();
        } finally {
            @unlink($credentials);
        }

        // Dropped first, so a trigger cannot refill a table emptied after it.
        $this->dropTriggersRoutinesAndEvents();
        $this->endOtherConnections();
        Schema::dropAllViews();
        $this->emptyQueueAndCache();
        $this->sessionsTable();
    }

    /**
     * The database client and the option that keeps it to SQL. An archive is untrusted input, and the client otherwise
     * runs `\!` shell lines and reads any file `source` names: MariaDB's has --sandbox, MySQL's (8.0.40, 8.4.3 and later)
     * --commands=OFF. A client with neither is refused.
     *
     * @return array{string, string}
     *
     * @throws RuntimeException When there is no client, or it cannot be kept to SQL.
     */
    private function client(): array
    {
        $find = new Process(['sh', '-c', 'command -v mariadb || command -v mysql']);
        throw_if($find->run() !== 0, new RuntimeException('No database client (mariadb or mysql) is installed.'));
        $tool = trim($find->getOutput());

        $help = new Process([$tool, '--help']);
        $help = $help->run() === 0 ? $help->getOutput() : '';
        foreach (['--sandbox' => '--sandbox', '--commands' => '--commands=OFF'] as $listed => $option) {
            if (preg_match('/^\s*'.preg_quote($listed, '/').'\b/m', $help)) {
                return [$tool, $option];
            }
        }

        throw new RuntimeException("{$tool} cannot be kept from running commands in the dump: install a MariaDB client, or MySQL 8.0.40 or later.");
    }

    /** Drops every trigger, stored routine and event in the database. Their names are the archive's, so each is quoted. */
    private function dropTriggersRoutinesAndEvents(): void
    {
        $schema = DB::getDatabaseName();
        $found = [
            ...array_map(fn ($row) => ['TRIGGER', $row->name], DB::select(
                'SELECT TRIGGER_NAME AS name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$schema])),
            ...array_map(fn ($row) => [$row->type, $row->name], DB::select(
                'SELECT ROUTINE_TYPE AS type, ROUTINE_NAME AS name FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?', [$schema])),
            ...array_map(fn ($row) => ['EVENT', $row->name], DB::select(
                'SELECT EVENT_NAME AS name FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ?', [$schema])),
        ];

        foreach ($found as [$type, $name]) {
            // MariaDB lists a package's body as a routine of its own, gone with the package.
            if (in_array($type, ['TRIGGER', 'PROCEDURE', 'FUNCTION', 'EVENT', 'PACKAGE'], true)) {
                DB::unprepared("DROP {$type} IF EXISTS `".str_replace('`', '``', $name).'`');
            }
        }
    }

    /** Ends every other connection to the database, which stops an event instance the drop left running. */
    private function endOtherConnections(): void
    {
        $others = DB::select('SELECT ID AS id FROM information_schema.PROCESSLIST WHERE DB = ? AND ID <> CONNECTION_ID()',
            [DB::getDatabaseName()]);
        foreach ($others as $row) {
            try {
                DB::unprepared('KILL '.(int) $row->id);
            } catch (QueryException) {
                // The connection ended on its own.
            }
        }
    }

    /** Empties the queue tables and the database cache tables, and makes any the dump left out as their migrations do. */
    private function emptyQueueAndCache(): void
    {
        $tables = [
            (string) config('queue.connections.database.table', 'jobs') => function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            },
            (string) config('queue.batching.table', 'job_batches') => function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            },
            (string) config('queue.failed.table', 'failed_jobs') => function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            },
            (string) config('cache.stores.database.table', 'cache') => function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            },
            (string) (config('cache.stores.database.lock_table') ?? 'cache_locks') => function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration')->index();
            },
        ];
        foreach ($tables as $name => $columns) {
            Schema::hasTable($name) ? DB::table($name)->truncate() : Schema::create($name, $columns);
        }
    }

    /** Drops the sessions table and makes it again as the users migration does. */
    private function sessionsTable(): void
    {
        $table = (string) config('session.table');
        Schema::dropIfExists($table);
        Schema::create($table, function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }
}
