<?php

namespace App\Backup;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * The database dump step tekstacks:backup uses, and packages that back the database up their own way reuse: a
 * consistent dump without locking tables, compressed and checked complete. Needs only the dump tool and the app's own
 * database login, never server settings.
 */
class DatabaseDump
{
    /**
     * Dumps the default connection's database into $to, gzip compressed, and returns the compressed size in bytes.
     *
     * @throws RuntimeException When the database is not MariaDB or MySQL, or the dump fails or comes out incomplete.
     */
    public function to(string $to): int
    {
        $db = self::connection();
        $credentials = self::credentials($db);

        try {
            $tool = (new Process(['sh', '-c', 'command -v mariadb-dump || command -v mysqldump']))->mustRun()->getOutput();
            (new Process(['bash', '-o', 'pipefail', '-c', self::command(trim($tool), $credentials, $db, $to)]))->setTimeout(3600)->mustRun();

            // A dump that is cut short has no closing line; gzip -t catches a broken file.
            (new Process(['gzip', '-t', $to]))->mustRun();
            $tail = (new Process(['bash', '-o', 'pipefail', '-c', 'gzip -dc '.escapeshellarg($to).' | tail -c 200']))->mustRun()->getOutput();
            throw_unless(str_contains($tail, 'Dump completed'), new RuntimeException('The dump did not finish: it has no closing line.'));

            clearstatcache(true, $to);

            return (int) filesize($to);
        } finally {
            @unlink($credentials);
        }
    }

    /** The name of the database a dump holds. */
    public function database(): string
    {
        return self::connection()['database'];
    }

    /**
     * The shell line that dumps the database into $dump, compressed. The login comes from the credentials file, never the
     * command line. The session table is left out, so a copied dump holds no live sessions; a restore signs everyone out.
     *
     * @param  array{database: string}  $db
     */
    public static function command(string $tool, string $credentials, array $db, string $dump): string
    {
        return sprintf('%s --defaults-extra-file=%s --single-transaction --quick --routines --triggers --hex-blob --no-tablespaces --default-character-set=utf8mb4 --ignore-table=%s %s | gzip -6 > %s',
            escapeshellarg($tool), escapeshellarg($credentials), escapeshellarg($db['database'].'.'.config('session.table')),
            escapeshellarg($db['database']), escapeshellarg($dump));
    }

    /**
     * The app's database login in a file only this process can read, for the client tools' --defaults-extra-file, so
     * the password is never on the command line where ps would show it. The caller deletes it.
     *
     * @param  array<string, mixed>  $db
     */
    public static function credentials(array $db): string
    {
        $credentials = tempnam(sys_get_temp_dir(), 'dbc');
        chmod($credentials, 0600);
        file_put_contents($credentials, "[client]\nuser=\"{$db['username']}\"\npassword=\"".addcslashes((string) $db['password'], '"\\')."\"\n"
            .(filled($db['unix_socket'] ?? null) ? "socket=\"{$db['unix_socket']}\"\n" : "host=\"{$db['host']}\"\nport={$db['port']}\n"));

        return $credentials;
    }

    /**
     * The default connection's settings.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException When the database is not MariaDB or MySQL.
     */
    public static function connection(): array
    {
        $db = config('database.connections.'.config('database.default'));
        throw_unless(in_array($db['driver'] ?? null, ['mysql', 'mariadb'], true), new RuntimeException('The backup dumps MariaDB or MySQL only.'));

        return $db;
    }
}
