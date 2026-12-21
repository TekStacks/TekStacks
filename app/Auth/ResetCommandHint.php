<?php

namespace App\Auth;

use Illuminate\Container\Attributes\Bind;

/**
 * Whether Forgot password names the server's reset command, `php artisan user:reset-password`, which it
 * does only while mail is off; with mail on the link is mailed and the command is not shown. The core's
 * default shows it, since whoever runs the install can run the command. A package whose customers have no server to
 * run it on binds one that hides it.
 *
 * @api
 */
#[Bind(ShowResetCommandHint::class)]
interface ResetCommandHint
{
    public function shown(): bool;
}
