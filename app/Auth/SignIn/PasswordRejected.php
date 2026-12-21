<?php

namespace App\Auth\SignIn;

use RuntimeException;

/** A refused password. The message is safe to show and reads the same whether or not the account exists. */
class PasswordRejected extends RuntimeException
{
    public function __construct(string $message, public readonly bool $throttled = false)
    {
        parent::__construct($message);
    }
}
