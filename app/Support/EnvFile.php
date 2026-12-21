<?php

namespace App\Support;

use Dotenv\Repository\RepositoryInterface;
use Illuminate\Support\Env;
use InvalidArgumentException;
use RuntimeException;

/**
 * Writes .env lines. Each caller names the keys it may set, so none of them can write APP_KEY or anything else by
 * mistake. A write replaces a key's line or adds one, and never leaves .env half written.
 */
class EnvFile
{
    /** A new .env is readable by its owner only: it is about to hold secrets. */
    private const NEW_FILE_MODE = 0600;

    /**
     * @param  list<string>  $keys  the only keys this writer sets
     * @param  RepositoryInterface|null  $env  the process environment as Laravel loaded it; Laravel's own by default
     */
    public function __construct(private array $keys, private ?RepositoryInterface $env = null) {}

    public function path(): string
    {
        return app()->environmentFilePath();
    }

    public function writable(): bool
    {
        return is_file($this->path()) && is_writable($this->path());
    }

    /**
     * The keys of the allowlist the process environment sets rather than .env, where a write would change nothing.
     * Laravel loads .env into an immutable repository, which refuses to overwrite only a variable it did not load
     * itself; writing a key's own value back asks exactly that, and changes nothing either way. With the configuration
     * cached nothing is loaded, so every key set is the server's.
     *
     * @return list<string>
     */
    public function fromServer(): array
    {
        $env = $this->env ?? Env::getRepository();

        return array_values(array_filter($this->keys, function (string $key) use ($env) {
            $value = $env->get($key);

            return $value !== null && ! $env->set($key, $value);
        }));
    }

    /**
     * Sets each key in .env, replacing its line or adding one, and takes out the lines of the keys to forget. A null
     * value is written as null, which env() reads as null.
     *
     * @param  array<string, string|null>  $values  keys from the allowlist only
     * @param  list<string>  $forget  keys from the allowlist only
     */
    public function write(array $values, array $forget = []): void
    {
        if ($others = array_diff([...array_keys($values), ...$forget], $this->keys)) {
            throw new InvalidArgumentException('Only '.implode(', ', $this->keys).' may be written here: '.implode(', ', $others).' is not one.');
        }
        // The callers validate too, but a newline or any other control character would let a value add a line, so
        // the writer refuses them itself, whoever calls it. The message names the key, never the value.
        foreach ($values as $key => $value) {
            if ($value !== null && preg_match('/[\x00-\x1F\x7F]/', $value)) {
                throw new InvalidArgumentException($key.' holds a control character, which .env cannot take.');
            }
        }

        $env = is_file($this->path()) ? (string) file_get_contents($this->path()) : '';
        $added = [];

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->format($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $env)) {
                $env = preg_replace_callback($pattern, fn () => $line, $env);
            } else {
                $added[] = $line;
            }
        }

        foreach ($forget as $key) {
            $env = (string) preg_replace('/^'.preg_quote($key, '/').'=.*(\R|\z)/m', '', $env);
        }

        if ($added !== []) {
            $env = ($env === '' ? '' : rtrim($env, "\n")."\n\n").implode("\n", $added)."\n";
        }

        $this->replace($env);
    }

    /**
     * Writes the new .env beside the old one and renames it over, so a full disk or a crash mid-write leaves .env (its
     * APP_KEY and VAULT_KEY with it) whole. A symlinked .env keeps its link: the file it points to is replaced. The mode
     * is kept, and a missing .env is created readable by its owner only; the owner becomes whoever runs the write, as
     * the folder allows.
     */
    private function replace(string $contents): void
    {
        $path = self::target($this->path());
        $temporary = dirname($path).'/.'.basename($path).'.'.bin2hex(random_bytes(6)).'.tmp';
        $mode = is_file($path) ? fileperms($path) & 0777 : self::NEW_FILE_MODE;

        $handle = @fopen($temporary, 'x');
        if ($handle === false) {
            throw new RuntimeException("Could not write beside {$path}, so .env is unchanged.");
        }
        try {
            // The mode is set before anything is written, so the secrets are never readable more widely than in .env.
            $written = @chmod($temporary, $mode) && $this->fill($temporary, $handle, $contents);
            $written = fclose($handle) && $written;
            if (! $written || ! @rename($temporary, $path)) {
                throw new RuntimeException("Could not finish writing {$path}, so .env is unchanged.");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * The file a .env path names: itself, or the file a link points to, even one not there yet (the Docker image
     * links .env into its data root before the first write).
     */
    public static function target(string $path): string
    {
        if ($real = realpath($path)) {
            return $real;
        }
        if (is_link($path) && ($link = readlink($path)) !== false) {
            return str_starts_with($link, '/') ? $link : dirname($path).'/'.$link;
        }

        return $path;
    }

    /**
     * Puts the contents into the new file and onto the disk before it is renamed over .env.
     *
     * @param  resource  $handle
     */
    protected function fill(string $temporary, $handle, string $contents): bool
    {
        return @fwrite($handle, $contents) === strlen($contents) && fflush($handle) && fsync($handle);
    }

    private function format(?string $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (preg_match('/\A[A-Za-z0-9_.@:\/+=\-]+\z/', $value)) {
            return $value;
        }

        return '"'.addcslashes($value, '\\"$').'"';
    }
}
