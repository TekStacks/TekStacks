<?php

namespace App\Install;

use App\Support\EnvFile;
use App\Vault\ServerVaultKey;
use Dotenv\Dotenv;
use Dotenv\Repository\RepositoryInterface;
use Illuminate\Support\Env;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Never replaces a value .env or the server's environment already sets: a new APP_KEY or VAULT_KEY makes encrypted
 * data unreadable for good, and a new password locks out the server created with the old one.
 */
class FirstBootEnv
{
    public const KEYS = [
        'REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET', 'FILESYSTEM_DISK', ...ConfirmAddress::KEYS,
        ...self::DATABASE, ...self::REDIS, ...self::BROADCASTING_KEYS,
    ];

    private const DATABASE = ['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

    private const REDIS = ['REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD', 'CACHE_STORE', 'QUEUE_CONNECTION'];

    /** The app publishes to the reverb service on the compose network. */
    private const BROADCASTING_KEYS = ['BROADCAST_CONNECTION', 'REVERB_HOST', 'REVERB_PORT', 'REVERB_SCHEME'];

    private const BROADCASTING = [
        'BROADCAST_CONNECTION' => 'reverb',
        'REVERB_HOST' => 'reverb',
        'REVERB_PORT' => '8080',
        'REVERB_SCHEME' => 'http',
    ];

    /** The bundled servers' names on the compose network. */
    public const MARIADB_HOST = 'mariadb';

    public const REDIS_HOST = 'redis';

    private const PASSWORD_LENGTH = 40;

    private readonly EnvFile $env;

    /** @param  RepositoryInterface|null  $server  the process environment as Laravel loaded it; Laravel's own by default */
    public function __construct(private readonly ?RepositoryInterface $server = null)
    {
        $this->env = new EnvFile(self::KEYS, $server);
    }

    /** The file .env names, which on Docker is a link into the data root. */
    public function path(): string
    {
        return EnvFile::target($this->env->path());
    }

    /**
     * Writes what is missing and returns the names of the keys it wrote, never their values.
     *
     * @param  string|null  $mariadbPasswordFile  the bundled MariaDB's password file, or null when it is not bundled
     * @param  string|null  $redisConfigFile  the bundled Redis's config file, or null when it is not bundled
     * @return list<string>
     *
     * @throws RuntimeException When .env or a server's file cannot be written.
     */
    public function apply(?string $mariadbPasswordFile, ?string $redisConfigFile, bool $reverb = false): array
    {
        $install = new InstallEnvFile($this->server);
        $written = [];
        if ($install->writeMinimal()) {
            $written = array_keys(InstallEnvFile::MINIMAL);
        }
        if ($install->writeNameWhenMissing()) {
            $written[] = 'APP_NAME';
        }
        if ($install->generateKeyWhenEmpty()) {
            $written[] = 'APP_KEY';
        }
        $vault = app(ServerVaultKey::class)->ensure();
        if ($vault === ServerVaultKey::FAILED) {
            throw new RuntimeException('Could not write VAULT_KEY to '.$this->env->path().'.');
        }
        if ($vault === ServerVaultKey::MADE) {
            $written[] = 'VAULT_KEY';
        }

        $values = array_filter([
            'REVERB_APP_ID' => (string) random_int(100_000, 999_999),
            'REVERB_APP_KEY' => Str::lower(Str::random(20)),
            'REVERB_APP_SECRET' => Str::lower(Str::random(20)),
            'FILESYSTEM_DISK' => 'local',
        ], fn (string $key) => $this->missing($key), ARRAY_FILTER_USE_KEY);

        if ($mariadbPasswordFile !== null && $this->missing('DB_CONNECTION') && $this->missing('DB_HOST')) {
            $values += [
                'DB_CONNECTION' => 'mariadb',
                'DB_HOST' => self::MARIADB_HOST,
                'DB_PORT' => '3306',
                'DB_DATABASE' => 'tekstacks',
                'DB_USERNAME' => 'tekstacks',
                'DB_PASSWORD' => $this->mariadbPassword($mariadbPasswordFile),
            ];
        }

        if ($redisConfigFile !== null && $this->missing('REDIS_HOST')) {
            $values += [
                'REDIS_HOST' => self::REDIS_HOST,
                'REDIS_PORT' => '6379',
                'REDIS_PASSWORD' => $this->password(),
                'CACHE_STORE' => 'redis',
                'QUEUE_CONNECTION' => 'redis',
            ];
        }

        if ($reverb) {
            $values += array_filter(self::BROADCASTING, fn (string $key) => $this->missing($key), ARRAY_FILTER_USE_KEY);
        }

        $values += $this->address();

        if ($values !== []) {
            $this->env->write($values);
        }
        if ($redisConfigFile !== null) {
            $this->writeRedisConfig($redisConfigFile);
        }

        return array_values(array_unique([...$written, ...array_keys($values)]));
    }

    /**
     * @return array<string, string>
     *
     * @throws RuntimeException
     */
    private function address(): array
    {
        $url = trim((string) ($this->server ?? Env::getRepository())->get('TEKSTACKS_URL'));
        if ($url === '' || ! $this->missing('TEKSTACKS_TLS')) {
            return [];
        }

        $host = (string) parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);
        try {
            [$url, $mode] = app(ConfirmAddress::class)->validated(['url' => $url, 'tls' => TlsMode::forHost($host)->value]);
        } catch (ValidationException $e) {
            throw new RuntimeException('TEKSTACKS_URL is not an address TekStacks can be served on. '.$e->validator->errors()->first());
        }

        return ['APP_URL' => $url, 'TEKSTACKS_TLS' => $mode->value];
    }

    /** Whether neither .env nor the server's environment sets the key. */
    private function missing(string $key): bool
    {
        return trim((string) ($this->current()[$key] ?? '')) === '' && (new EnvFile([$key], $this->server))->fromServer() === [];
    }

    /** @return array<string, string|null> */
    private function current(): array
    {
        return is_file($this->env->path()) ? Dotenv::parse((string) file_get_contents($this->env->path())) : [];
    }

    /**
     * The password MariaDB creates its user with on its first start. One already in its file is kept, since the
     * database may have been created with it; a new one goes into the file before .env, so the two always agree.
     */
    private function mariadbPassword(string $file): string
    {
        $kept = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($kept !== '') {
            return $kept;
        }

        $password = $this->password();
        $this->writeSecret($file, $password);

        return $password;
    }

    /**
     * Redis reads its password at every start, so its config follows .env on each boot, and only while .env points at
     * the bundled Redis: pointed at another server, the bundled one is left as it was.
     */
    private function writeRedisConfig(string $file): void
    {
        $env = $this->current();
        if (($env['REDIS_HOST'] ?? null) !== self::REDIS_HOST || trim((string) ($env['REDIS_PASSWORD'] ?? '')) === '') {
            return;
        }

        $this->writeSecret($file, 'requirepass '.$env['REDIS_PASSWORD']."\n");
    }

    private function password(): string
    {
        return Str::random(self::PASSWORD_LENGTH);
    }

    /** Writes the file readable by its owner only, from the first byte, in a folder only its owner may enter. */
    private function writeSecret(string $file, string $contents): void
    {
        $folder = dirname($file);
        if (! is_dir($folder) && ! @mkdir($folder, 0700, true)) {
            throw new RuntimeException("Could not create {$folder}.");
        }

        $temporary = $folder.'/.'.basename($file).'.'.bin2hex(random_bytes(6)).'.tmp';
        $previous = umask(0077);
        try {
            $done = @file_put_contents($temporary, $contents) === strlen($contents) && @chmod($temporary, 0600) && @rename($temporary, $file);
        } finally {
            umask($previous);
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
        if (! $done) {
            throw new RuntimeException("Could not write {$file}.");
        }
    }
}
