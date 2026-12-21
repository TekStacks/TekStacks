<?php

namespace App\Docs;

/**
 * One badge a package shows on a documentation page (PageAdditions): a label, and a link when it has a url.
 *
 * @api
 */
final readonly class PageBadge
{
    public function __construct(
        public string $label,
        public ?string $url = null,
    ) {}
}
