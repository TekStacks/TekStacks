<?php

namespace App\Imports;

use RuntimeException;

/**
 * Thrown by an adapter when the provider asks to slow down, such as for a rate limit. The sync is tried again after
 * the wait, and it does not count as a failed sync.
 *
 * @api
 */
class TryLater extends RuntimeException
{
    /** @param  int  $seconds  how long the provider asked to wait */
    public function __construct(public readonly int $seconds = 60, string $message = 'The provider asked to try again later.')
    {
        parent::__construct($message);
    }
}
