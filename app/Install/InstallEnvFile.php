<?php

namespace App\Install;

use App\Support\EnvFile;
use Dotenv\Dotenv;
use Dotenv\Repository\RepositoryInterface;
use Illuminate\Encryption\Encrypter;

/**
 * The .env a bare metal install starts from: `tekstacks:install` writes a minimal one when there is none and
 * generates APP_KEY when it is empty, since the browser installer's sessions need a key. It is the one writer allowed
 * to name APP_KEY, and it never replaces a key that is set: that would lock every encrypted column for good.
 */
class InstallEnvFile extends EnvFile
{
    /**
     * What a server with nothing configured yet boots on: the app's name, sessions and cache on
     * files and the queue on the database, so nothing needs Redis, and mail off. Not .env.example, which is the dev and
     * CI file (Redis, database sessions). No DB_CONNECTION: the installer leaves it unset until its database step
     * writes the DB_* keys (InstallState::configured()).
     */
    public const MINIMAL = [
        'APP_NAME' => self::NAME,
        'SESSION_DRIVER' => 'file',
        'CACHE_STORE' => 'file',
        'QUEUE_CONNECTION' => 'database',
        'MAIL_ENABLED' => 'false',
    ];

    /** The app's name, in mail headers, page titles and the default From name. */
    public const NAME = 'TekStacks';

    /** @param  RepositoryInterface|null  $env  the process environment as Laravel loaded it; Laravel's own by default */
    public function __construct(?RepositoryInterface $env = null)
    {
        parent::__construct(['APP_KEY', 'APP_URL', ...array_keys(self::MINIMAL)], $env);
    }

    /**
     * Writes the minimal .env when there is none, and says whether it did. APP_URL is the configured one (Laravel's
     * default on a fresh server) until the browser installer asks for the address; APP_KEY follows.
     */
    public function writeMinimal(): bool
    {
        if (is_file($this->path())) {
            return false;
        }

        $this->write(['APP_URL' => (string) config('app.url')] + self::MINIMAL);

        return true;
    }

    /**
     * Writes APP_NAME when .env has none, and says whether it did; without it the app calls itself Laravel. A name .env
     * or the server's environment sets is left alone.
     */
    public function writeNameWhenMissing(): bool
    {
        if (in_array('APP_NAME', $this->fromServer(), true) || ! is_file($this->path())) {
            return false;
        }

        $current = Dotenv::parse((string) file_get_contents($this->path()))['APP_NAME'] ?? '';
        if (trim((string) $current) !== '') {
            return false;
        }

        $this->write(['APP_NAME' => self::NAME]);

        return true;
    }

    /**
     * Generates APP_KEY when .env leaves it empty, and says whether it did. Whether it is empty is read from the file
     * itself, never env(), which reads null with the configuration cached. A key the server's environment sets is left
     * alone, since it wins over .env.
     */
    public function generateKeyWhenEmpty(): bool
    {
        if ($this->fromServer() !== []) {
            return false;
        }

        $current = is_file($this->path()) ? (Dotenv::parse((string) file_get_contents($this->path()))['APP_KEY'] ?? '') : '';
        if (trim((string) $current) !== '') {
            return false;
        }

        $this->write(['APP_KEY' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')))]);

        return true;
    }
}
