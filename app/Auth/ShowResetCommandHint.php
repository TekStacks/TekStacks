<?php

namespace App\Auth;

/** The core's default: the people signing in run the server too, so the reset command is theirs to use. */
final class ShowResetCommandHint implements ResetCommandHint
{
    public function shown(): bool
    {
        return true;
    }
}
