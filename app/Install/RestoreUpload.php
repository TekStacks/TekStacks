<?php

namespace App\Install;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\File;

/**
 * The backup archive a browser uploads to the installer, in pieces sent in order. It belongs to the browser session
 * that started it, under a name only that session holds, and is readable by this user alone, since it holds APP_KEY
 * and VAULT_KEY. An upload another session left behind is deleted once it is a day old.
 */
class RestoreUpload
{
    /** The largest piece one request may carry, below PHP's default post_max_size. */
    public const PIECE_BYTES = 4 * 1024 * 1024;

    /** The largest archive the installer takes; a larger one is restored with tekstacks:restore on the server. */
    public const MAX_BYTES = 2 * 1024 * 1024 * 1024;

    protected const SESSION_KEY = 'install.restore_upload';

    protected const EXTENSION = '.tar.gz';

    private const ABANDONED_SECONDS = 86400;

    /**
     * Adds a piece at $offset and returns how many bytes the upload holds. A piece at 0 starts a new upload.
     *
     * @throws InstallStepFailed When the piece is too large, out of order, or makes the archive too large.
     */
    public function append(Session $session, int $offset, string $piece): int
    {
        if (strlen($piece) > self::PIECE_BYTES) {
            throw new InstallStepFailed('That piece of the upload is too large.');
        }

        if ($offset === 0) {
            $this->discard($session);
            $this->pruneAbandoned();
            $session->put(static::SESSION_KEY, bin2hex(random_bytes(16)));
        }

        $path = $this->pathFor($session);
        $size = $path !== null && is_file($path) ? filesize($path) : 0;
        if ($path === null || $size !== $offset) {
            throw new InstallStepFailed('The upload was interrupted. Choose the archive and upload it again.');
        }

        if ($size + strlen($piece) > $this->maxBytes()) {
            $this->discard($session);

            throw new InstallStepFailed($this->tooLarge());
        }

        File::ensureDirectoryExists(dirname($path), 0700);
        $umask = umask(0077);
        try {
            file_put_contents($path, $piece, FILE_APPEND | LOCK_EX);
        } finally {
            umask($umask);
        }
        clearstatcache(true, $path);

        return (int) filesize($path);
    }

    /** The whole upload this session made, or null when it has none. */
    public function path(Session $session): ?string
    {
        $path = $this->pathFor($session);

        return $path !== null && is_file($path) ? $path : null;
    }

    public function discard(Session $session): void
    {
        $path = $this->pathFor($session);
        if ($path !== null) {
            File::delete($path);
        }
        $session->forget(static::SESSION_KEY);
    }

    /** Deletes every upload, any session's, since each holds a whole database and its keys. */
    public function discardAll(): void
    {
        File::deleteDirectory($this->folder());
    }

    private function pathFor(Session $session): ?string
    {
        $id = $session->get(static::SESSION_KEY);

        return is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id) ? $this->folder().'/'.$id.static::EXTENSION : null;
    }

    private function pruneAbandoned(): void
    {
        foreach (File::glob($this->folder().'/*'.static::EXTENSION) as $file) {
            if (filemtime($file) < time() - self::ABANDONED_SECONDS) {
                File::delete($file);
            }
        }
    }

    public function maxBytes(): int
    {
        return self::MAX_BYTES;
    }

    protected function tooLarge(): string
    {
        return 'The archive is larger than 2 GB. Copy it to the server and run php artisan tekstacks:restore there instead.';
    }

    protected function folder(): string
    {
        return storage_path('framework/install-restore');
    }
}
