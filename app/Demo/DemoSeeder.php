<?php

namespace App\Demo;

use App\Models\Tenant;

/**
 * A package's demo data and marketing screenshots, added to the demo companies after the core's own. A package adds
 * one from its provider's boot():
 *
 *     $this->app->make(\App\Demo\DemoRegistry::class)->add(new HelpDeskDemo);
 *
 * @api
 */
interface DemoSeeder
{
    /**
     * Adds the package's records to a demo company demo:seed has just built. Called with no tenant set; do the work
     * inside $company->run(), which sets the company, its admin and the present time.
     */
    public function seed(DemoCompany $company): void;

    /**
     * The package's shots of this demo company for demo:shots, called inside its tenancy: each a name, a path and any
     * of the manifest's settings (scripts/marketing-shots.mjs). The core adds the sign in and its defaults.
     *
     * @return list<array<string, mixed>>
     */
    public function shots(Tenant $tenant): array;
}
