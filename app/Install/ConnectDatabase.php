<?php

namespace App\Install;

use App\Audit\Audit;
use App\Support\EnvFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The installer's database step, the one class that connects TekStacks to its MariaDB server: it tests the
 * connection, loads the core baseline and migrates (installed packages' migrations included), then writes the DB_*
 * keys to .env. It checks no permission: the install token gate is what lets anyone reach it, so every route to it
 * sits behind EnsureInstallUnlocked.
 *
 * .env is written last. A configured database that cannot be read makes the install count as sealed
 * (InstallState::sealed()), which closes the installer, so the keys go in only once the database is migrated; a step
 * that fails part way leaves the install unconfigured, and submitting the form again picks the migration up.
 */
class ConnectDatabase
{
    /** The only keys this step writes. */
    public const KEYS = ['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

    public function __construct(private readonly DatabaseProbe $probe) {}

    /**
     * @param  array<string, mixed>  $input  host, port, database, username and password, as the form posts them
     *
     * @throws ValidationException When a field is missing or malformed.
     * @throws InstallStepFailed When the database cannot be used. Nothing is written to .env.
     */
    public function __invoke(array $input): void
    {
        $settings = $this->validate($input);
        $settings['port'] = (int) $settings['port'];
        $settings['password'] ??= '';

        if (ProbeHostGuard::refuses($settings['host'])) {
            throw new InstallStepFailed('TekStacks does not connect to link-local or cloud metadata addresses, such as 169.254.169.254. Enter your database server\'s own address.');
        }

        $env = new EnvFile(self::KEYS);
        if (! (is_file($env->path()) ? is_writable($env->path()) : is_writable(dirname($env->path())))) {
            throw new InstallStepFailed('The web server cannot write '.$env->path().', where the installer saves the database settings. Let it write that file, then try again.');
        }

        $this->refuseAnotherApplication($settings);
        $this->migrate($settings);

        try {
            $env->write([
                'DB_CONNECTION' => 'mariadb',
                'DB_HOST' => $settings['host'],
                'DB_PORT' => (string) $settings['port'],
                'DB_DATABASE' => $settings['database'],
                'DB_USERNAME' => $settings['username'],
                'DB_PASSWORD' => $settings['password'],
            ]);
        } catch (RuntimeException $e) {
            throw new InstallStepFailed('The database is set up, but its settings could not be saved: '.$e->getMessage().' Fix that, then connect again.');
        }

        Audit::record('install', 'database_connected', null, [
            'host' => $settings['host'],
            'port' => $settings['port'],
            'database' => $settings['database'],
            'username' => $settings['username'],
        ]);
    }

    /**
     * The fields' rules, shared with StoreInstallDatabaseRequest so the form and this class refuse the same input.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            // A host name, an IPv4 or an IPv6 address: nothing that could add to the connection string.
            'host' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._:\-]+\z/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_\-]+\z/'],
            'username' => ['required', 'string', 'max:80', 'not_regex:/[\x00-\x1F\x7F]/'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'host.regex' => 'Enter a host name or an IP address.',
            'database.regex' => 'Use letters, digits, underscores and dashes only.',
            'username.not_regex' => 'The user name cannot hold control characters.',
            'password.not_regex' => 'The password cannot hold control characters.',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{host: string, port: int|string, database: string, username: string, password: string|null}
     */
    private function validate(array $input): array
    {
        return Validator::make($input, self::rules(), self::messages())->validate();
    }

    /**
     * Connects, and refuses any database that is neither empty nor already TekStacks': loading the baseline drops and
     * recreates the tables it names, which would destroy another application's. An empty database is a new install;
     * one holding TekStacks' own install_state table is this install's step that stopped part way, and migrating
     * picks it up. A migrations table alone proves nothing, since every Laravel application has one.
     *
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $settings
     */
    private function refuseAnotherApplication(array $settings): void
    {
        $tables = $this->probe->connect($settings['host'], $settings['port'], $settings['database'], $settings['username'], $settings['password'])
            ->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

        if ($tables !== [] && ! in_array('install_state', $tables, true)) {
            throw new InstallStepFailed("The database {$settings['database']} already holds tables that are not TekStacks'. Use an empty database, so nothing in it is overwritten.");
        }
    }

    /**
     * Points this request's mariadb connection at the new server, since it booted with none, and migrates. On an empty
     * database Laravel loads the core baseline (database/schema/mariadb-schema.sql) first, then runs every migration it
     * does not record, the packages' among them.
     *
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $settings
     */
    private function migrate(array $settings): void
    {
        config([
            'database.connections.mariadb' => [...(array) config('database.connections.mariadb'), ...array_intersect_key($settings, array_flip(['host', 'port', 'database', 'username', 'password']))],
            'database.default' => 'mariadb',
        ]);
        DB::purge('mariadb');

        try {
            $failed = Artisan::call('migrate', ['--database' => 'mariadb', '--force' => true]) !== 0;
        } catch (Throwable $e) {
            report($e);
            $failed = true;
        }

        if ($failed) {
            throw new InstallStepFailed('The database connected, but setting up its tables failed. The server log has the details. Fix the problem, then connect again: the installer picks up where it stopped.');
        }
    }
}
