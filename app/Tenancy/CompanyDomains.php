<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;

/**
 * @api
 */
#[Bind(NoCompanyDomains::class)]
interface CompanyDomains
{
    /** @return list<string> the verified hostnames that serve the company now, lowercase */
    public function serving(Tenant $tenant): array;

    /** The one of them links use instead of the company's address, if any. */
    public function primary(Tenant $tenant): ?string;

    /** Why the company's subdomain cannot change now, such as a hostname pointing at it, or null when it can. */
    public function subdomainHeld(Tenant $tenant): ?string;
}
