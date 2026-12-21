<?php

namespace App\Admin;

use Closure;
use Illuminate\Support\Str;

/**
 * Domains a package serves for every company, such as a mail domain, which banned names treat as TekStacks' own: never
 * an entry on the list, and already a TekStacks address when staff check a name. A package adds them from its service
 * provider's boot(), read when asked so a configuration change shows at once:
 *
 *     $this->app->make(ReservedDomains::class)->add(fn () => config('widgets.domain'));
 *
 * @api
 */
final class ReservedDomains
{
    /** @var list<Closure(): ?string> */
    private array $domains = [];

    /** @param  Closure(): ?string  $domain  the domain, or null when the package serves none */
    public function add(Closure $domain): static
    {
        $this->domains[] = $domain;

        return $this;
    }

    /** @return list<string> lowercased, without the ones that are not set */
    public function all(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (Closure $domain) => Str::lower(trim((string) $domain())), $this->domains))));
    }
}
