<?php

namespace App\Console\Overrides;

use App\Install\DowngradeCheck;
use App\Install\RecordInstallState;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Events\SchemaLoaded;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\MySqlConnection;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

class Migrate extends MigrateCommand
{
    public function __construct(Migrator $migrator, Dispatcher $dispatcher)
    {
        parent::__construct($migrator, $dispatcher);

        $this->addOption(DowngradeCheck::OVERRIDE, null, InputOption::VALUE_NONE, 'Run even when this code is older than the version that last migrated the database');
    }

    public function handle()
    {
        if (! $this->option(DowngradeCheck::OVERRIDE) && ($refusal = $this->refusal()) !== null) {
            $this->components->error($refusal);

            return self::FAILURE;
        }

        $result = parent::handle();

        if ($result === self::SUCCESS && ! $this->option('pretend')) {
            $this->migrator->usingConnection($this->option('database'), fn () => app(RecordInstallState::class)->migrated());
        }

        return $result;
    }

    /**
     * Loads the baseline over the app's own connection instead of the mariadb or mysql client, which a bare metal
     * server need not have. A dump ends every statement at the end of a line and writes a newline inside a value as
     * \n, so splitting at a semicolon that ends a line finds each statement.
     */
    protected function loadSchemaState()
    {
        $connection = $this->migrator->resolveConnection($this->option('database'));
        if (! $connection instanceof MySqlConnection || ! is_file($path = $this->schemaPath($connection))) {
            parent::loadSchemaState();

            return;
        }

        $this->components->info('Loading stored database schemas.');
        $this->components->task($path, function () use ($connection, $path) {
            $this->migrator->deleteRepository();
            $this->loadDump($connection, (string) file_get_contents($path));
        });
        $this->newLine();

        $this->dispatcher->dispatch(new SchemaLoaded($connection, $path));
    }

    private function loadDump(Connection $connection, string $dump): void
    {
        foreach (preg_split('/;\s*\n/', $dump) as $statement) {
            if (trim($statement) !== '') {
                $connection->unprepared($statement);
            }
        }
    }

    private function refusal(): ?string
    {
        return $this->migrator->usingConnection($this->option('database'), function () {
            try {
                return app(DowngradeCheck::class)->refusal();
            } catch (Throwable) {
                // A database that cannot be read has no version to compare. The migration that follows reports why it
                // cannot be read, or creates it when it does not exist yet.
                return null;
            }
        });
    }
}
