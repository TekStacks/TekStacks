<?php

namespace App\Backup;

use App\Audit\Audit;
use App\Install\InstallState;
use App\Install\RecordInstallState;
use App\Modules\CoreVersion;
use App\Support\EnvFile;
use Illuminate\Encryption\Encrypter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Restores a tekstacks:backup archive: writes APP_KEY and VAULT_KEY back to .env, loads the database and the local
 * files, migrates forward and seals. Everything that can refuse the archive is checked before anything is changed.
 */
class RestoreBackup
{
    public function __construct(
        private readonly DatabaseLoad $load,
        private readonly InstallState $installed,
        private readonly RecordInstallState $state,
        private readonly CoreVersion $core,
        private readonly Filesystem $files,
    ) {}

    /**
     * @param  callable(): void  $confirmSealed  Called before anything changes when the install is already sealed; it
     *                                           throws RestoreRefused to stop the restore.
     * @param  OutputInterface|null  $output  Where the migration writes what it runs.
     * @return list<string> What the self-hoster still has to know once it is restored.
     *
     * @throws RestoreRefused When the archive or this install cannot take the restore. Nothing was changed.
     * @throws RestoreFailed When a step failed after the restore started.
     */
    public function __invoke(string $file, callable $confirmSealed, ?OutputInterface $output = null): array
    {
        $staging = sys_get_temp_dir().'/tekstacks-restore-'.bin2hex(random_bytes(8));

        try {
            $archive = $this->unpack($file, $staging);
            $this->refuseNewer($archive['manifest']);
            $this->ensureDatabase();
            if ($this->installed->sealed()) {
                $confirmSealed();
            }

            $notes = [];
            $this->runSteps([
                'write APP_KEY and VAULT_KEY to .env' => function () use ($archive, &$notes) {
                    $notes = [...$notes, ...$this->writeKeys($archive['keys'])];
                },
                'load the database' => fn () => $this->load->from($staging.'/database.sql.gz'),
                'restore the files' => function () use ($staging, $archive, &$notes) {
                    $notes = [...$this->restoreFiles($staging, $archive['manifest']), ...$notes];
                },
                'migrate the database forward' => fn () => Artisan::call('migrate', ['--force' => true], $output) === 0
                    || throw new RuntimeException('php artisan migrate failed.'),
                // Roles, permissions and settings cached from the database just replaced would be read instead of the restored ones.
                'clear the cache' => fn () => Artisan::call('cache:clear') === 0
                    || throw new RuntimeException('php artisan cache:clear failed.'),
                'seal the install' => fn () => Audit::record('install', 'restored', $this->state->seal(), [
                    'version' => $archive['manifest']['version'],
                    'backed_up_at' => $archive['manifest']['created_at'] ?? null,
                ]),
            ]);

            return $notes;
        } finally {
            $this->files->deleteDirectory($staging);
        }
    }

    /**
     * Runs each step in order. A step that fails stops the restore, naming it and what was already done, since a half
     * restored install has to be finished by hand or by restoring again.
     *
     * @param  array<string, callable>  $steps
     *
     * @throws RestoreFailed
     */
    private function runSteps(array $steps): void
    {
        $done = [];
        foreach ($steps as $step => $run) {
            try {
                $run();
            } catch (Throwable $e) {
                report($e);

                throw new RestoreFailed($step, $e, $done);
            }
            $done[] = $step;
        }
    }

    /**
     * Unpacks the archive into a staging folder only this user can read (it holds both keys), after checking every
     * member is one a backup writes, and reads it.
     *
     * @return array{manifest: array<string, mixed>, keys: array{APP_KEY: string, VAULT_KEY: string}}
     *
     * @throws RestoreRefused When the archive is not a whole, safe tekstacks:backup archive this install can take.
     */
    private function unpack(string $file, string $staging): array
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new RestoreRefused("{$file} is not a file this user can read.");
        }
        $this->checkMembers($file);

        $umask = umask(0077);
        try {
            $this->files->makeDirectory($staging, 0700);
            (new Process(['tar', '-xzf', $file, '-C', $staging, '--no-same-owner', '--no-same-permissions']))->setTimeout(3600)->mustRun();
        } finally {
            umask($umask);
        }

        foreach (['database.sql.gz', 'keys.env', 'manifest.json'] as $member) {
            if (! is_file($staging.'/'.$member)) {
                throw new RestoreRefused("The archive has no {$member}, so it is not a whole tekstacks:backup archive.");
            }
        }
        if ((new Process(['gzip', '-t', $staging.'/database.sql.gz']))->setTimeout(3600)->run() !== 0) {
            throw new RestoreRefused('The archive\'s database.sql.gz is damaged.');
        }

        $manifest = $this->manifest($staging.'/manifest.json');
        $local = ($manifest['files']['disk'] ?? null) === 'local';
        if ($local && ! is_dir($staging.'/attachments')) {
            throw new RestoreRefused('The archive\'s manifest says it holds the files, but it has no attachments folder.');
        }
        if ($local && config('filesystems.disks.attachments.driver') !== 'local') {
            throw new RestoreRefused('The archive holds the files, but this install keeps its files on S3. Set the file storage to this server\'s disk, restore, then move the files.');
        }

        return ['manifest' => $manifest, 'keys' => $this->keys($staging.'/keys.env')];
    }

    /**
     * Refuses an archive holding anything a backup never writes: a member outside database.sql.gz, keys.env,
     * manifest.json and attachments/, a path that climbs out with .. or starts at /, and anything that is not a plain
     * file or folder (a link could point a later member anywhere on the server).
     *
     * @throws RestoreRefused When the archive cannot be listed or holds such a member.
     */
    private function checkMembers(string $file): void
    {
        try {
            $names = $this->lines(['tar', '-tzf', $file]);
            $listing = $this->lines(['tar', '-tvzf', $file]);
        } catch (ProcessFailedException) {
            throw new RestoreRefused("{$file} is not a .tar.gz archive tar can read.");
        }
        if (count($names) !== count($listing)) {
            throw new RestoreRefused('The archive\'s members could not be told apart.');
        }

        foreach ($names as $i => $name) {
            $safe = preg_match('#^(database\.sql\.gz|keys\.env|manifest\.json|attachments/?|attachments/.+)$#', $name)
                && ! preg_match('#(^|/)\.\.(/|$)#', $name)
                && in_array($listing[$i][0], ['-', 'd'], true);
            if (! $safe) {
                throw new RestoreRefused("The archive holds {$name}, which a tekstacks:backup archive never holds.");
            }
        }
    }

    /**
     * @param  list<string>  $command
     * @return list<string>
     */
    private function lines(array $command): array
    {
        $output = (new Process($command))->setTimeout(3600)->mustRun()->getOutput();

        return array_values(array_filter(explode("\n", $output), fn (string $line) => $line !== ''));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RestoreRefused When it is not a manifest with a plain X.Y.Z version.
     */
    private function manifest(string $path): array
    {
        $manifest = json_decode((string) file_get_contents($path), true);
        if (! is_array($manifest) || ! is_string($manifest['version'] ?? null) || ! preg_match('/^\d+\.\d+\.\d+$/', $manifest['version'])) {
            throw new RestoreRefused('The archive\'s manifest.json has no TekStacks version, so it is not a tekstacks:backup archive.');
        }

        return $manifest;
    }

    /**
     * Refuses an archive a newer TekStacks wrote: this install's migrations cannot read a schema they do not know.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function refuseNewer(array $manifest): void
    {
        if (version_compare($manifest['version'], $this->core->version, '>')) {
            throw new RestoreRefused("This archive is from TekStacks {$manifest['version']}, newer than this install ({$this->core->version}). Update TekStacks to {$manifest['version']} or later, then restore.");
        }
    }

    /** @throws RestoreRefused */
    private function ensureDatabase(): void
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            throw new RestoreRefused('The database cannot be reached. Fix the database settings in .env, then restore again.');
        }
    }

    /**
     * APP_KEY and VAULT_KEY from the archive's keys.env, its only lines.
     *
     * @return array{APP_KEY: string, VAULT_KEY: string}
     *
     * @throws RestoreRefused When APP_KEY is missing or not a key for the app's cipher.
     */
    private function keys(string $path): array
    {
        $keys = ['APP_KEY' => '', 'VAULT_KEY' => ''];
        foreach (preg_split('/\R/', (string) file_get_contents($path)) as $line) {
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            if (array_key_exists($key, $keys)) {
                $keys[$key] = $value;
            }
        }
        if ($keys['APP_KEY'] === '') {
            throw new RestoreRefused('The archive\'s keys.env has no APP_KEY.');
        }
        $raw = str_starts_with($keys['APP_KEY'], 'base64:') ? base64_decode(substr($keys['APP_KEY'], 7), true) : $keys['APP_KEY'];
        if ($raw === false || ! Encrypter::supported($raw, (string) config('app.cipher'))) {
            throw new RestoreRefused('The archive\'s APP_KEY is not a key this install can encrypt with.');
        }

        return $keys;
    }

    /**
     * Writes both keys into .env, changing no other line, and has the rest of the restore use them. A key the server's
     * environment sets overrides .env, so a different value there is named.
     *
     * @param  array{APP_KEY: string, VAULT_KEY: string}  $keys
     * @return list<string>
     */
    private function writeKeys(array $keys): array
    {
        $env = new EnvFile(array_keys($keys));
        $overridden = array_values(array_filter($env->fromServer(), fn (string $key) => (string) Env::get($key) !== $keys[$key]));
        $env->write($keys);

        config(['app.key' => $keys['APP_KEY'], 'vault.key' => $keys['VAULT_KEY'] === '' ? null : $keys['VAULT_KEY']]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        return array_map(fn (string $key) => "{$key} is also set in the server's environment, which wins over .env: set it there to the value in .env, then restart TekStacks, or encrypted fields and the Vault cannot be read.", $overridden);
    }

    /**
     * Replaces the uploaded files with the archive's, when the archive holds them. Files on S3 stay in their bucket.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    private function restoreFiles(string $staging, array $manifest): array
    {
        if (($manifest['files']['disk'] ?? null) !== 'local') {
            return ['The files are in the S3 bucket '.($manifest['files']['bucket'] ?? '(not named)').'; they were not in the archive.'];
        }

        $root = rtrim((string) config('filesystems.disks.attachments.root'), '/');
        $this->files->ensureDirectoryExists($root);
        $this->files->cleanDirectory($root);
        $this->files->copyDirectory($staging.'/attachments', $root) || throw new RuntimeException("The files could not be copied into {$root}.");

        return [];
    }
}
