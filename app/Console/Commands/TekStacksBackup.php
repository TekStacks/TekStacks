<?php

namespace App\Console\Commands;

use App\Admin\AdminSide;
use App\Backup\DatabaseDump;
use App\Modules\CoreVersion;
use App\Notifications\Admin\TekStacksBackupFailed;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * A self-hoster's backup: one .tar.gz in the backups folder (filesystems.backup_path) holding
 *
 * - database.sql.gz, the shared dump step (App\Backup\DatabaseDump);
 * - attachments/, the uploaded files when they are on this server's disk. Files on S3 stay there: the manifest names
 *   their bucket and none are copied in;
 * - keys.env, APP_KEY and VAULT_KEY, since encrypted columns and the Vault cannot be read without them;
 * - manifest.json: the TekStacks version, the time, the database and where the files are.
 *
 * Holding both keys makes the archive a secret on its own, so the command runs under umask 0077 (every file it makes is
 * created readable by its owner alone), writes the archive 0600 and says so.
 *
 * After a successful backup only the newest KEEP archives stay. Pruning touches only files named exactly as this command
 * names its archives, since the folder may be a NAS share holding other things, and never runs after a failure. A
 * failure tells the site admins (AdminSide): on a self-hosted install, the company's Admins.
 */
class TekStacksBackup extends Command
{
    protected $signature = 'tekstacks:backup';

    protected $description = 'Back up the database, files and keys into one archive';

    public const KEEP = 7;

    /** The name this command gives its archives: tekstacks-Ymd-His.tar.gz, in UTC. */
    public const ARCHIVE = '/^tekstacks-\d{8}-\d{6}\.tar\.gz$/';

    public const WARNING = 'This archive holds APP_KEY and VAULT_KEY: anyone who has it can read every encrypted field and open the Vault. Store it like a password.';

    public function handle(DatabaseDump $dump, CoreVersion $core, Filesystem $files): int
    {
        $umask = umask(0077);

        try {
            return $this->backUp($dump, $core, $files);
        } finally {
            umask($umask);
        }
    }

    private function backUp(DatabaseDump $dump, CoreVersion $core, Filesystem $files): int
    {
        $folder = (string) config('filesystems.backup_path');
        $archive = $folder.'/tekstacks-'.now('UTC')->format('Ymd-His').'.tar.gz';
        $staging = sys_get_temp_dir().'/tekstacks-backup-'.bin2hex(random_bytes(8));

        try {
            // Inside the try: a backups folder that cannot be created is the likeliest failure, and Admins hear of it.
            $files->ensureDirectoryExists($folder, 0700);
            $files->makeDirectory($staging, 0700);
            $dump->to($staging.'/database.sql.gz');
            $this->secretFile($staging.'/keys.env', 'APP_KEY='.config('app.key')."\nVAULT_KEY=".config('vault.key')."\n");

            $disk = config('filesystems.disks.attachments');
            $local = ($disk['driver'] ?? null) === 'local';
            $this->secretFile($staging.'/manifest.json', json_encode([
                'version' => $core->version,
                'created_at' => now('UTC')->toIso8601String(),
                'database' => $dump->database(),
                'files' => $local ? ['disk' => 'local', 'included' => 'attachments'] : ['disk' => 's3', 'bucket' => $disk['bucket'] ?? null],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

            $tar = ['tar', '-czf', $archive, '-C', $staging, 'database.sql.gz', 'keys.env', 'manifest.json'];
            if ($local) {
                // The files go in under attachments/, whatever their folder on this server is called.
                $root = rtrim((string) $disk['root'], '/');
                $files->ensureDirectoryExists($root);
                $tar = [...$tar, '--transform', 's,^'.preg_quote(basename($root), ',').',attachments,', '-C', dirname($root), basename($root)];
            }

            // Created under umask 0077 before tar writes into it, so it is never readable by anyone else, even briefly.
            $this->secretFile($archive, '');
            (new Process($tar))->setTimeout(3600)->mustRun();
        } catch (\Throwable $e) {
            report($e);
            @unlink($archive);
            $this->components->error('Backup failed: '.$e->getMessage());
            app(AdminSide::class)->notify(new TekStacksBackupFailed($e->getMessage()));

            return self::FAILURE;
        } finally {
            $files->deleteDirectory($staging);
        }

        $this->components->info("Backed up to {$archive}.");
        $this->components->warn(self::WARNING);
        $this->prune($folder);

        return self::SUCCESS;
    }

    /** Removes all but the newest KEEP archives; the names sort by when they were taken. */
    private function prune(string $folder): void
    {
        $archives = collect(scandir($folder) ?: [])
            ->filter(fn (string $name) => preg_match(self::ARCHIVE, $name) && is_file($folder.'/'.$name) && ! is_link($folder.'/'.$name))
            ->sort()->values();

        foreach ($archives->slice(0, max(0, $archives->count() - self::KEEP)) as $old) {
            unlink($folder.'/'.$old);
        }
    }

    private function secretFile(string $path, string $contents): void
    {
        touch($path);
        chmod($path, 0600);
        file_put_contents($path, $contents);
    }
}
