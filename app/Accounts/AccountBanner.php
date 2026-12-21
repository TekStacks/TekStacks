<?php

namespace App\Accounts;

/**
 * A notice about the company's account shown to the person signed in: across the top of every page, or as a card in
 * the sidebar. Plain text, escaped when drawn; `$link` names a link to `$url`, placed between `$message` and `$after`.
 */
final readonly class AccountBanner
{
    public function __construct(
        public string $message,
        public string $link,
        public string $url,
        public string $after = '',
        public ?string $title = null,
        public bool $sidebar = false,
    ) {}
}
