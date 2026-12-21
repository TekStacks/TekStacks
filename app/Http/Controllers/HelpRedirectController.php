<?php

namespace App\Http\Controllers;

use App\Support\HelpSite;
use Illuminate\Http\RedirectResponse;

/** Sends an old `/help/...` address, on any host, permanently to the same page on the Help site. */
class HelpRedirectController
{
    /** A page path: letters, digits, dots, dashes and underscores between single slashes, never `..`. */
    public const PATH = '(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*(?:[A-Za-z0-9_-][A-Za-z0-9._-]*)?';

    public function __invoke(?string $path = null): RedirectResponse
    {
        return redirect()->away(HelpSite::url($path), 301);
    }
}
