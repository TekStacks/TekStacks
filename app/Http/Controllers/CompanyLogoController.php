<?php

namespace App\Http\Controllers;

use App\Branding\CompanyLogo;
use App\Tenancy\Tenancy;
use Illuminate\Http\Response;

/**
 * One of the company's logos, for its pages and its sign in page, so no sign in is needed. Each slot serves its own
 * file only; a page asks for the slot a fallback resolves to. /branding/logo is the wide light one.
 */
class CompanyLogoController
{
    public function __invoke(Tenancy $tenancy, string $slot = 'wide_light'): Response
    {
        $png = CompanyLogo::ownPng($tenancy->tenant(), $slot);
        abort_unless($png, 404);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
