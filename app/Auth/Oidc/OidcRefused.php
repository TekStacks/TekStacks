<?php

namespace App\Auth\Oidc;

use RuntimeException;

/** The message is safe to show to the person signing in. */
class OidcRefused extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
