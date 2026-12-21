<?php

namespace App\Frontend;

/**
 * Vite entries packages add to every page drawn in the app's layout, after the core's own app.js, so what they
 * register on alpine:init is there before Alpine starts. A package adds its entry from its service provider's boot():
 *
 *     $this->app->make(PageScripts::class)->add('packages/widgets/resources/js/widgets.js');
 *
 * vite.config.js builds each package's resources/js/*.js as an entry of its own.
 *
 * @api
 */
final class PageScripts
{
    /** @var list<string> */
    private array $entries = [];

    public function add(string $entry): static
    {
        if (! in_array($entry, $this->entries, true)) {
            $this->entries[] = $entry;
        }

        return $this;
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->entries;
    }
}
