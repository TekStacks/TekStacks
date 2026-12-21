<?php

namespace App\Install;

use App\Audit\Audit;
use App\Support\EnvFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The installer's optional Redis step, the one class that points TekStacks' cache and queue at Redis: it tests
 * the connection, then writes the REDIS_* keys with CACHE_STORE and QUEUE_CONNECTION set to redis. Skipping writes
 * both drivers as the database instead, which suits a small install. It checks no
 * permission: the install token gate is what lets anyone reach it, so every route to it sits behind
 * EnsureInstallUnlocked.
 */
class ConnectRedis
{
    /** The only keys this step writes. */
    public const KEYS = ['REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD', 'CACHE_STORE', 'QUEUE_CONNECTION'];

    public function __construct(private readonly RedisProbe $probe) {}

    /**
     * @param  array<string, mixed>  $input  host, port and password, as the form posts them
     *
     * @throws ValidationException When a field is missing or malformed.
     * @throws InstallStepFailed When Redis cannot be used. Nothing is written to .env.
     */
    public function __invoke(array $input): void
    {
        $settings = $this->validate($input);
        $settings['port'] = (int) $settings['port'];
        $settings['password'] = ($settings['password'] ?? '') === '' ? null : $settings['password'];

        if (ProbeHostGuard::refuses($settings['host'])) {
            throw new InstallStepFailed('TekStacks does not connect to link-local or cloud metadata addresses, such as 169.254.169.254. Enter your Redis server\'s own address.');
        }

        $env = $this->writableEnv();
        $this->probe->check($settings['host'], $settings['port'], $settings['password']);

        $this->write($env, [
            'REDIS_HOST' => $settings['host'],
            'REDIS_PORT' => (string) $settings['port'],
            'REDIS_PASSWORD' => $settings['password'],
            'CACHE_STORE' => 'redis',
            'QUEUE_CONNECTION' => 'redis',
        ]);

        Audit::record('install', 'redis_connected', null, ['host' => $settings['host'], 'port' => $settings['port']]);
    }

    /**
     * Skips Redis: the cache moves from the minimal .env's files to the database, and the queue stays there.
     *
     * @throws InstallStepFailed When .env cannot be written.
     */
    public function skip(): void
    {
        $this->write($this->writableEnv(), ['CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database']);

        Audit::record('install', 'redis_skipped');
    }

    /** @throws InstallStepFailed When the web server cannot write .env. */
    private function writableEnv(): EnvFile
    {
        $env = new EnvFile(self::KEYS);
        if (! (is_file($env->path()) ? is_writable($env->path()) : is_writable(dirname($env->path())))) {
            throw new InstallStepFailed('The web server cannot write '.$env->path().', where the installer saves the Redis settings. Let it write that file, then try again.');
        }

        return $env;
    }

    /**
     * Writes the keys, then tells this request's installer the cache store the next boot reads, so the step counts as
     * done (InstallSteps). The cache itself stays on files until the seal, as every installer request keeps it.
     *
     * @param  array<string, string|null>  $values
     */
    private function write(EnvFile $env, array $values): void
    {
        try {
            $env->write($values);
        } catch (RuntimeException $e) {
            throw new InstallStepFailed('The Redis settings could not be saved: '.$e->getMessage().' Fix that, then try again.');
        }

        config(['install.configured_cache' => $values['CACHE_STORE']]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{host: string, port: int|string, password: string|null}
     */
    private function validate(array $input): array
    {
        return Validator::make($input, [
            // A host name, an IPv4 or an IPv6 address: nothing that could add to the connection.
            'host' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._:\-]+\z/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'password' => ['nullable', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
        ], [
            'host.regex' => 'Enter a host name or an IP address.',
            'password.not_regex' => 'The password cannot hold control characters.',
        ])->validate();
    }
}
