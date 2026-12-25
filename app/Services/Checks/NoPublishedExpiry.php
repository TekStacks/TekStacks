<?php

namespace App\Services\Checks;

use Illuminate\Http\Client\Response;
use Throwable;

/**
 * A lookup that worked, or could not be made, where nothing publishes a usable expiry: the recorded date stays. The
 * registrar is given when the registry names one.
 */
final class NoPublishedExpiry extends CheckFailed
{
    public function __construct(string $message, Throwable|Response|string|null $cause = null, public readonly ?string $registrar = null)
    {
        parent::__construct($message, $cause);
    }
}
