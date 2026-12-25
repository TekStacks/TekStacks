<?php

namespace App\Console\Commands;

use App\Install\DowngradeCheck;
use App\Install\InstallEnvFile;
use App\Install\InstallState;
use App\Modules\CoreVersion;
use App\Support\OutboundFailure;
use App\Update\ReleaseSource;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class TekStacksUpdate extends Command
{
    protected $signature = 'tekstacks:update
        {version? : The release to update to, as X.Y.Z; the newest when left out}
        {--tarball= : A release tarball on this server, for an install that is not a git checkout}
        {--allow-downgrade : Install a release older than the running one, for a deliberate rollback}';

    protected $description = 'Back up, then update TekStacks to a newer release';

    public function handle(InstallState $state, CoreVersion $core, InstallEnvFile $env): int
    {
        $version = $this->argument('version');
        if ($version !== null && ! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            $this->components->error('Name the release as a plain X.Y.Z version, for example 1.4.0.');

            return self::FAILURE;
        }
        if (! $state->sealed()) {
            $this->components->error('TekStacks is not installed yet: run php artisan tekstacks:install first.');

            return self::FAILURE;
        }

        $this->nameWhenMissing($env);

        if ($this->call('tekstacks:backup') !== self::SUCCESS) {
            $this->components->error('The backup failed, so nothing was updated.');

            return self::FAILURE;
        }
        $backup = $this->newestBackup();
        $downgrade = (bool) $this->option(DowngradeCheck::OVERRIDE);

        try {
            $release = $this->laravel->make(ReleaseSource::class, ['tarball' => $this->option('tarball')]);
            $target = $release->fetch($version);
            if (version_compare($target, $core->version, '<') && ! $downgrade) {
                throw new RuntimeException("TekStacks {$target} is older than the running {$core->version}. To roll back on "
                    .'purpose, run the update again with --'.DowngradeCheck::OVERRIDE.'.');
            }
            $release->install($target);
            // A Help folder left in public by an older release would be served instead of the /help redirect.
            (new Filesystem)->deleteDirectory(public_path('help'));

            // The code on disk is the new release from here on, so every step runs in a process of its own.
            $this->step('composer install', ['composer', 'install', '--no-dev', '--no-interaction', '--optimize-autoloader']);
            $this->step('php artisan migrate', $this->artisan('migrate', '--force', ...($downgrade ? ['--'.DowngradeCheck::OVERRIDE] : [])));
            $this->step('php artisan optimize', $this->artisan('optimize'));
            $this->step('php artisan queue:restart', $this->artisan('queue:restart'));
        } catch (RuntimeException $e) {
            OutboundFailure::log('TekStacks update failed', $e, ['version' => $version ?? 'latest']);
            $this->components->error($e->getMessage());
            $this->line("The backup taken before the update: {$backup}");

            return self::FAILURE;
        }

        $this->components->info("TekStacks is updated to {$target}.");
        $this->line("The backup taken before the update: {$backup}");

        return self::SUCCESS;
    }

    /**
     * Gives an install with no APP_NAME the app's name. A .env that cannot be written only warns: the update does not
     * need the name.
     */
    private function nameWhenMissing(InstallEnvFile $env): void
    {
        try {
            if ($env->writeNameWhenMissing()) {
                $this->components->info('Wrote APP_NAME=TekStacks in .env.');
            }
        } catch (RuntimeException $e) {
            $this->components->warn('Could not write APP_NAME to .env: '.$e->getMessage());
        }
    }

    /** @param list<string> $command */
    private function step(string $name, array $command): void
    {
        $this->components->task($name, function () use ($name, $command) {
            $result = Process::path(base_path())->timeout(1800)->run($command);

            if ($result->failed()) {
                throw new RuntimeException("{$name} failed: ".trim($result->errorOutput() ?: $result->output()));
            }
        });
    }

    /** @return list<string> */
    private function artisan(string ...$arguments): array
    {
        return [PHP_BINARY, 'artisan', ...$arguments];
    }

    private function newestBackup(): string
    {
        $folder = (string) config('filesystems.backup_path');
        $archives = array_values(array_filter(scandir($folder) ?: [], fn (string $name) => preg_match(TekStacksBackup::ARCHIVE, $name) === 1));
        sort($archives);

        return $folder.'/'.end($archives);
    }
}
