<?php

namespace App\Install;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The install token: the one credential that opens the browser installer. The
 * plain token exists only in what issue() returns, which tekstacks:install prints once; the file in storage/framework
 * holds its sha256 and the time it was issued. It is good for 24 hours, and issuing another replaces it.
 */
class InstallToken
{
    public const LENGTH = 48;

    public const TTL_HOURS = 24;

    private readonly string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? storage_path('framework/install.token');
    }

    /**
     * Issues a new token, replacing any earlier one, and returns it: the only copy there will ever be.
     *
     * The file is written beside its final name and renamed over it, so a reader never sees half a record. It is
     * 0644: the web server usually runs as another user than the shell that issues the token, and the file holds only
     * a hash.
     *
     * @throws RuntimeException When the file cannot be written.
     */
    public function issue(): string
    {
        $token = Str::random(self::LENGTH);
        $record = json_encode(['hash' => hash('sha256', $token), 'created_at' => Carbon::now('UTC')->toIso8601String()]);
        $temporary = $this->path.'.'.bin2hex(random_bytes(4));

        if (@file_put_contents($temporary, $record) === false || ! @chmod($temporary, 0644) || ! @rename($temporary, $this->path)) {
            @unlink($temporary);

            throw new RuntimeException("The install token could not be written to {$this->path}. The user running this command needs write access to that folder.");
        }

        return $token;
    }

    /** Whether $token is the current token and has not expired, compared in constant time. */
    public function verify(string $token): bool
    {
        $record = $this->record();

        return $record !== null && Carbon::now()->lt($record['expires_at']) && hash_equals($record['hash'], hash('sha256', $token));
    }

    /** Whether a token was issued and its file is still there, expired or not: what mounts the install routes. */
    public function exists(): bool
    {
        return is_file($this->path);
    }

    /** Deletes the token, so it opens nothing: at the seal, and when a reset reopens the installer. */
    public function delete(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }
    }

    /** When the current token expires, or null when none was issued or the file cannot be read. */
    public function expiresAt(): ?Carbon
    {
        return $this->record()['expires_at'] ?? null;
    }

    /**
     * @return array{hash: string, expires_at: Carbon}|null
     */
    private function record(): ?array
    {
        $record = is_file($this->path) ? json_decode((string) @file_get_contents($this->path), true) : null;

        if (! is_string($record['hash'] ?? null) || ! is_string($record['created_at'] ?? null)) {
            return null;
        }

        try {
            return ['hash' => $record['hash'], 'expires_at' => Carbon::parse($record['created_at'])->addHours(self::TTL_HOURS)];
        } catch (Throwable) {
            return null;
        }
    }
}
