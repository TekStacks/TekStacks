<?php

namespace App\Console\Commands;

use App\Backup\RestoreBackup;
use App\Backup\RestoreFailed;
use App\Backup\RestoreRefused;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Restores a tekstacks:backup archive onto a new or existing server. Over a sealed install it asks for the company name
 * typed back first.
 */
class TekStacksRestore extends Command
{
    protected $signature = 'tekstacks:restore {file : The tekstacks:backup archive to restore}';

    protected $description = 'Restore the database, files and keys from a tekstacks:backup archive';

    public function handle(RestoreBackup $restore): int
    {
        try {
            $notes = $restore((string) $this->argument('file'), fn () => $this->confirmOverwrite(), $this->output);
        } catch (RestoreRefused $e) {
            $this->error($e->getMessage());
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        } catch (RestoreFailed $e) {
            $this->error($e->getMessage());
            $this->warn($e->advice());

            return self::FAILURE;
        }

        $this->info('Restored. Everyone signs in again, since sign in sessions are not in a backup.');
        foreach ($notes as $note) {
            $this->warn($note);
        }

        return self::SUCCESS;
    }

    /**
     * Has the company name typed back from a terminal, as tekstacks:install --reset does. A database whose tables are
     * missing or broken reads as sealed; with no company to read, it confirms with APP_NAME, since restoring onto a
     * broken database is what a restore is for.
     *
     * @throws RestoreRefused When there is no terminal, or the name is not typed back.
     */
    private function confirmOverwrite(): void
    {
        if (! $this->input->isInteractive()) {
            throw new RestoreRefused('Restoring over a sealed install needs a terminal, to type the company name back.');
        }

        try {
            $name = (string) (Tenant::query()->oldest('id')->value('name') ?? config('app.name'));
        } catch (Throwable) {
            $name = (string) config('app.name');
        }

        $this->warn('This install is live. The restore replaces its database, its files and its keys.');
        if ($this->ask("Type the company name ({$name}) to confirm") !== $name) {
            throw new RestoreRefused('The name did not match.');
        }
    }
}
