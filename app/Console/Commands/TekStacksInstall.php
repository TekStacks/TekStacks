<?php

namespace App\Console\Commands;

use App\Install\ConfirmAddress;
use App\Install\ConnectDatabase;
use App\Install\ConnectMail;
use App\Install\ConnectRedis;
use App\Install\ConnectStorage;
use App\Install\DockerStack;
use App\Install\FinishInstall;
use App\Install\InstallEnvFile;
use App\Install\InstallState;
use App\Install\InstallStepFailed;
use App\Install\InstallToken;
use App\Install\Preflight;
use App\Install\RecordInstallState;
use App\Models\Tenant;
use App\Support\OutboundFailure;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The command line start of the installer on bare metal: a preflight, a .env with an APP_KEY,
 * the public storage link, and the install token the browser installer asks for.
 */
class TekStacksInstall extends Command
{
    protected $signature = 'tekstacks:install
        {--reset : Reopen a sealed install first, after typing the company name back}
        {--url= : The address to open the installer at, printed with the token (the Docker image gives it); with --unattended, the address TekStacks is served on}
        {--unattended : Finish the whole install from these options and TEKSTACKS_INSTALL_* environment variables, with no browser}
        {--tls= : letsencrypt, internal, certificate or proxy}
        {--db-host=} {--db-port=3306} {--db-database=} {--db-username=}
        {--redis-host= : Connects Redis; without it the cache and queue use the database}
        {--redis-port=6379}
        {--mail-host= : Sends mail through this SMTP server; without it mail is off}
        {--mail-port=587} {--mail-encryption=tls : tls (STARTTLS), ssl or none} {--mail-username=} {--mail-from=}
        {--mail-from-name= : The name mail comes from; the app name unless you set one}
        {--mail-test-to= : Sends a test message to this address}
        {--s3-bucket= : Stores files in this S3 compatible bucket; without it files stay on this server}
        {--s3-endpoint=} {--s3-region=} {--s3-path-style}
        {--company=} {--admin-name=} {--admin-email=} {--timezone=}';

    /** Read from the environment only, so they never reach the shell history or the process list. */
    private const SECRETS = [
        'db-password' => 'TEKSTACKS_INSTALL_DB_PASSWORD',
        'redis-password' => 'TEKSTACKS_INSTALL_REDIS_PASSWORD',
        'mail-password' => 'TEKSTACKS_INSTALL_MAIL_PASSWORD',
        's3-key' => 'TEKSTACKS_INSTALL_S3_KEY',
        's3-secret' => 'TEKSTACKS_INSTALL_S3_SECRET',
        'admin-password' => 'TEKSTACKS_INSTALL_ADMIN_PASSWORD',
    ];

    protected $description = 'Check the server, then issue the token that opens the browser installer, or install unattended';

    public function handle(Preflight $preflight, InstallToken $installToken, InstallState $state, RecordInstallState $record, InstallEnvFile $env): int
    {
        if ($state->sealed() && ! $this->reset($record, $installToken)) {
            return self::FAILURE;
        }

        if (! $this->preflight($preflight)) {
            return self::FAILURE;
        }

        if (! $this->environmentFile($env)) {
            return self::FAILURE;
        }

        if (! DockerStack::running()) {
            $this->webWritablePaths($preflight);
        }
        $this->linkPublicStorage();

        if ($this->option('unattended')) {
            return $this->unattended();
        }

        try {
            $token = $installToken->issue();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $url = (string) $this->option('url') ?: (DockerStack::running() ? DockerStack::installerUrl() : '');
        $this->line($url !== ''
            ? "Open {$url} in a browser and paste this install token when it asks. It is shown"
            : 'Now open TekStacks in a browser at its address and paste this install token when it asks. It is shown');
        $this->line('only this once and expires in '.InstallToken::TTL_HOURS.' hours, at '.$installToken->expiresAt()->utc()->format('Y-m-d H:i').' UTC. Keep it private:');
        $this->newLine();
        $this->line("  <fg=yellow>{$token}</>");
        $this->newLine();
        $this->line(DockerStack::running()
            ? 'Lost it, or it expired? Run docker compose restart app from the TekStacks folder, where compose.yaml is, for a new one; the old one stops working.'
            : 'Lost it, or it expired? Run this command again for a new one; the old one stops working.');

        return self::SUCCESS;
    }

    /**
     * Unseals a sealed install when --reset is given from a terminal and the company name is typed back exactly, and
     * says whether it did. A sealed install with no company (never finished) confirms with APP_NAME instead. Needs a
     * readable database: an install that only reads as sealed because its database is down cannot be unsealed. Any
     * token already on disk is deleted with the seal, so only the one issued after the preflight opens the gate.
     */
    private function reset(RecordInstallState $record, InstallToken $installToken): bool
    {
        if (! $this->option('reset')) {
            $this->error('This install is sealed: TekStacks is already installed. To reopen the installer, run php artisan tekstacks:install --reset.');

            return false;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Reopening a sealed install needs a terminal, to type the company name back.');

            return false;
        }

        try {
            $name = (string) (Tenant::query()->oldest('id')->value('name') ?? config('app.name'));
        } catch (Throwable $e) {
            $settings = (array) config('database.connections.'.config('database.default'));
            OutboundFailure::log('Database connection failed', $e, ['host' => $settings['host'] ?? null, 'port' => (int) ($settings['port'] ?? 0)], [$settings['password'] ?? null]);
            $this->error('The database cannot be reached, so the seal can be neither checked nor cleared. Fix the database settings in .env, then try again.');

            return false;
        }

        $this->warn('This reopens the installer on an install that is already live.');
        if ($this->ask("Type the company name ({$name}) to confirm") !== $name) {
            $this->error('The name did not match. Nothing was changed.');

            return false;
        }

        $record->unseal();
        // A token left from before the seal must not reopen the gate, even when the preflight below then fails.
        $installToken->delete();
        $this->warn('The install is unsealed. The installer is open until it is sealed again.');

        return true;
    }

    /**
     * Writes a minimal .env when there is none, APP_NAME when it is missing and APP_KEY when it is empty, and says
     * whether .env is ready. The new key is not in this run's configuration, so nothing after it may encrypt.
     */
    private function environmentFile(InstallEnvFile $env): bool
    {
        try {
            if ($env->writeMinimal()) {
                $this->info('Wrote a minimal .env: sessions and cache on files, the queue on the database, mail off.');
            }
            if ($env->writeNameWhenMissing()) {
                $this->info('Wrote APP_NAME=TekStacks in .env.');
            }
            if ($env->generateKeyWhenEmpty()) {
                $this->info('Generated APP_KEY in .env. Keep a copy somewhere safe: encrypted data cannot be read without it.');
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return false;
        }

        return true;
    }

    /** Nothing is sealed until the last step, so a step that stops leaves the install open to run again. */
    private function unattended(): int
    {
        $steps = [
            'Database' => [
                ['host' => 'db-host', 'port' => 'db-port', 'database' => 'db-database', 'username' => 'db-username', 'password' => 'db-password'],
                fn (array $input) => app(ConnectDatabase::class)($input) ?? 'Database connected and migrated.',
            ],
            'Address' => [
                ['url' => 'url', 'tls' => 'tls'],
                fn (array $input) => app(ConfirmAddress::class)($input) ?? 'Address saved.',
            ],
            'Redis' => [
                ['host' => 'redis-host', 'port' => 'redis-port', 'password' => 'redis-password'],
                fn (array $input) => $this->filled('redis-host')
                    ? app(ConnectRedis::class)($input) ?? 'Redis connected.'
                    : app(ConnectRedis::class)->skip() ?? 'No Redis: the cache and queue use the database.',
            ],
            'Mail' => [
                ['host' => 'mail-host', 'port' => 'mail-port', 'encryption' => 'mail-encryption', 'username' => 'mail-username', 'password' => 'mail-password', 'from_address' => 'mail-from', 'from_name' => 'mail-from-name', 'test_to' => 'mail-test-to'],
                fn (array $input) => $this->filled('mail-host') ? $this->connectMail($input) : app(ConnectMail::class)->skip() ?? 'Mail is off.',
            ],
            'File storage' => [
                ['endpoint' => 's3-endpoint', 'region' => 's3-region', 'bucket' => 's3-bucket', 'key' => 's3-key', 'secret' => 's3-secret'],
                fn (array $input) => $this->filled('s3-bucket')
                    ? app(ConnectStorage::class)([...$input, 'path_style' => $this->pathStyle()]) ?? 'File storage connected.'
                    : app(ConnectStorage::class)->local() ?? 'Files are stored on this server.',
            ],
            'Company' => [
                ['company' => 'company', 'name' => 'admin-name', 'email' => 'admin-email', 'password' => 'admin-password', 'timezone' => 'timezone'],
                // One password from the environment: there is nothing to retype.
                fn (array $input) => 'TekStacks is installed. Sign in as '.($admin = app(FinishInstall::class)([...$input, 'password_confirmation' => $input['password']]))->email.' at '.$admin->tenant->url('/').'.',
            ],
        ];

        foreach ($steps as $label => [$fields, $run]) {
            try {
                $this->info($run(array_map(fn (string $name) => $this->value($name), $fields)));
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $where = $fields[$field] ?? null;
                    $hint = $where === null ? '' : ' Set '.(isset(self::SECRETS[$where]) ? self::SECRETS[$where] : "--{$where} or ".$this->environmentName($where)).'.';
                    foreach ($messages as $message) {
                        $this->error("{$label}: {$message}{$hint}");
                    }
                }

                return self::FAILURE;
            } catch (InstallStepFailed $e) {
                $this->error("{$label}: {$e->getMessage()}");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /** @param  array<string, string|null>  $input */
    private function connectMail(array $input): string
    {
        $mail = app(ConnectMail::class);
        $mail($input);
        if ($input['test_to'] !== null) {
            $mail->sendTest($input['test_to']);

            return "Mail saved, and a test message sent to {$input['test_to']}.";
        }

        return 'Mail saved.';
    }

    private function pathStyle(): string
    {
        return $this->option('s3-path-style') || filter_var(Env::get($this->environmentName('s3-path-style')), FILTER_VALIDATE_BOOL) ? '1' : '0';
    }

    private function value(string $name): ?string
    {
        return isset(self::SECRETS[$name]) ? $this->fromEnvironment($name) : $this->setting($name);
    }

    private function setting(string $option): ?string
    {
        $given = $this->input->hasParameterOption('--'.$option) ? $this->option($option) : null;
        $value = $given ?? Env::get($this->environmentName($option)) ?? $this->option($option);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function filled(string $option): bool
    {
        return $this->setting($option) !== null;
    }

    private function fromEnvironment(string $name): ?string
    {
        $value = Env::get(self::SECRETS[$name]);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function environmentName(string $option): string
    {
        return 'TEKSTACKS_INSTALL_'.strtoupper(str_replace('-', '_', $option));
    }

    /** Names what the web server must be able to write before the browser installer can save anything. */
    private function webWritablePaths(Preflight $preflight): void
    {
        $this->newLine();
        $this->line('Your web server needs write access to:');
        foreach ($preflight->webWritablePaths() as $path => $reason) {
            $this->line("  {$path}, because {$reason}");
        }
    }

    /** Links public/storage, so uploaded files load. storage:link leaves a link that is already there. */
    private function linkPublicStorage(): void
    {
        if ($this->callSilently('storage:link') !== self::SUCCESS) {
            $this->warn('Could not link public storage: run php artisan storage:link, or uploaded files will not load.');
        }
    }

    /** Prints every check and, when any failed, each failure with what it found. */
    private function preflight(Preflight $preflight): bool
    {
        $results = $preflight->run();
        $this->table(['Check', 'Result', 'Detail'], array_map(
            fn (array $result) => [$result['check'], $result['passed'] ? 'pass' : 'FAIL', $result['detail']],
            $results,
        ));

        $failed = array_filter($results, fn (array $result) => ! $result['passed']);
        if ($failed === []) {
            $this->info('Preflight passed.');

            return true;
        }

        $this->error('Preflight failed. Fix these, then run php artisan tekstacks:install again:');
        foreach ($failed as $result) {
            $this->line("  {$result['check']}: {$result['detail']}");
        }

        return false;
    }
}
