<?php

namespace App\Console\Commands;

use App\Features\Feature;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\Checks\CheckService;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;

/** The daily check of every active certificate and domain, tenant by tenant. */
class CheckServices extends Command
{
    protected $signature = 'services:check';

    protected $description = 'Check the expiry of certificates on their hostnames and of domains at their registry';

    public function handle(Tenancy $tenancy, CheckService $check): int
    {
        $checked = 0;
        foreach (Tenant::query()->whereIn('id', Service::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('status', 'active')->whereIn('kind', ['certificate', 'domain'])->select('tenant_id'))->get() as $tenant) {
            if (! $tenant->hasFeature(Feature::Services)) {
                continue;
            }
            $tenancy->run($tenant, function () use ($check, &$checked) {
                Service::withoutGlobalScope(OrganizationScope::class)->where('status', 'active')->whereIn('kind', ['certificate', 'domain'])
                    ->each(function (Service $service) use ($check, &$checked) {
                        $check($service);
                        $checked++;
                    });
            });
        }
        $this->info("Checked {$checked} services.");

        return self::SUCCESS;
    }
}
