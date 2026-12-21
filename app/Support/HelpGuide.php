<?php

namespace App\Support;

/**
 * A Help guide on docs.tekstacks.org, named by its slug.
 *
 * @api
 */
final class HelpGuide
{
    /**
     * The address of a guide.
     *
     * @param  string  $path  the guide's slug, such as `assets/tag-series`
     */
    public static function url(string $path): string
    {
        return HelpSite::url($path.'.html');
    }
}
