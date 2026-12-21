<?php

namespace App\Tenancy;

use Illuminate\Container\Attributes\Bind;

/**
 * The names and domains no company may claim, beyond the platform floor in config/subdomains.php: asked by
 * SubdomainRule at sign up and rename, and by the packages that take a company's own domain.
 *
 * @api
 */
#[Bind(NoBannedNames::class)]
interface BannedNameCheck
{
    /** Whether a company may not have $slug as its subdomain. */
    public function blocksSubdomain(string $slug): bool;

    /** Whether $host is a banned domain or under one. */
    public function blocksDomain(string $host): bool;
}
