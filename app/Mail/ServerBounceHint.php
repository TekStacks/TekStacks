<?php

namespace App\Mail;

use App\Support\HelpSite;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** Sends the Admin to whoever runs the server, with a link to the Troubleshooting entry on clearing a bounce. */
final class ServerBounceHint implements BounceHint
{
    public function text(): Htmlable|string
    {
        return new HtmlString('Email bounced: no mail is sent to this address. Fix the address, or ask whoever runs this TekStacks server to clear it (<a href="'.e(HelpSite::url('self-hosting/troubleshooting.html#mail-does-not-send')).'" class="underline">Troubleshooting</a>).');
    }
}
