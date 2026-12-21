<?php

namespace App\Backup;

use RuntimeException;
use Throwable;

/** A restore that failed at a step, after the steps in $done had already changed the install. */
class RestoreFailed extends RuntimeException
{
    /**
     * @param  list<string>  $done
     */
    public function __construct(string $step, Throwable $cause, public readonly array $done)
    {
        parent::__construct("The restore failed while trying to {$step}: {$cause->getMessage()}", 0, $cause);
    }

    /** What the self-hoster does next, which depends on whether anything was already changed. */
    public function advice(): string
    {
        return $this->done === []
            ? 'Nothing was changed.'
            : 'Already done: '.implode(', ', $this->done).'. This install is half restored: fix the cause, then run the restore again with the same archive.';
    }
}
