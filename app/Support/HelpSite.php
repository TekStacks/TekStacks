<?php

namespace App\Support;

/** The Help guides at docs.tekstacks.org, the one base address every Help link in the app is built from. */
final class HelpSite
{
    public const BASE = 'https://docs.tekstacks.org';

    /**
     * The address of a Help page.
     *
     * @param  string|null  $page  the page path, such as `self-hosting/updating.html`, or null for the front page
     */
    public static function url(?string $page = null): string
    {
        return self::BASE.'/'.ltrim($page ?? '', '/');
    }
}
