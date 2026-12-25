<?php

namespace App\Install;

use App\Support\OutboundFailure;
use Redis;
use RuntimeException;
use Throwable;

/**
 * Whether the installer can reach a Redis server and sign in to it: a phpredis connection of its own with a short
 * timeout, a PING, and nothing else, changing no configuration. Each failure says what to fix, and never repeats the
 * password.
 */
class RedisProbe
{
    public const TIMEOUT_SECONDS = 5;

    private readonly bool $extensionLoaded;

    /** @param  bool|null  $extensionLoaded  whether phpredis is loaded; this PHP's answer when null */
    public function __construct(?bool $extensionLoaded = null)
    {
        $this->extensionLoaded = $extensionLoaded ?? extension_loaded('redis');
    }

    /** @throws InstallStepFailed When the server cannot be reached or refuses the password. */
    public function check(string $host, int $port, ?string $password): void
    {
        if (! $this->extensionLoaded) {
            throw new InstallStepFailed('This server\'s PHP has no redis extension, so TekStacks cannot use Redis. Install it (php-redis), or skip this step.');
        }

        $redis = new Redis;
        try {
            if (! @$redis->connect($host, $port, self::TIMEOUT_SECONDS)) {
                throw new RuntimeException('connection failed');
            }
            if ($password !== null && $password !== '' && ! @$redis->auth($password)) {
                throw new RuntimeException('AUTH refused: '.($redis->getLastError() ?? 'invalid password'));
            }
            $redis->ping();
        } catch (Throwable $e) {
            OutboundFailure::log('Installer Redis check failed', $e, ['host' => $host, 'port' => $port], [$password]);

            throw new InstallStepFailed(preg_match('/WRONGPASS|NOAUTH|invalid password|AUTH/i', $e->getMessage()) === 1
                ? $this->refused($host, $port)
                : $this->unreachable($host, $port, $e->getMessage()));
        } finally {
            try {
                $redis->close();
            } catch (Throwable) {
            }
        }
    }

    private function refused(string $host, int $port): string
    {
        return "The Redis server at {$host}:{$port} refused that password. Check it and try again.";
    }

    /** The client's own words come last; phpredis never repeats a password. */
    private function unreachable(string $host, int $port, string $detail): string
    {
        return "Could not reach a Redis server at {$host}:{$port}. Check the host and port, and that Redis is running. ({$detail})";
    }
}
