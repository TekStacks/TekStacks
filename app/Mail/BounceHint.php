<?php

namespace App\Mail;

use Illuminate\Container\Attributes\Bind;
use Illuminate\Contracts\Support\Htmlable;

/**
 * What the Users page says under an address that bounced: who can clear it once the address is fixed. The core's
 * default sends the Admin to whoever runs the server; a package whose staff clear it binds its own.
 *
 * @api
 */
#[Bind(ServerBounceHint::class)]
interface BounceHint
{
    /** Starts with "Email bounced: no mail is sent to this address." */
    public function text(): Htmlable|string;
}
