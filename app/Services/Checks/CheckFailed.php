<?php

namespace App\Services\Checks;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/** A check that could not be completed: the message is fit to show, and the cause is what the log keeps. */
class CheckFailed extends RuntimeException
{
    public function __construct(string $message, public readonly Throwable|Response|string|null $cause = null)
    {
        parent::__construct($message, previous: $cause instanceof Throwable ? $cause : null);
    }
}
