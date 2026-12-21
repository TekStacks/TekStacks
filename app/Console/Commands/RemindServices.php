<?php

namespace App\Console\Commands;

use App\Features\Feature;
use App\Models\License;
use App\Models\Service;
use App\Models\Tenant;
use App\Notifications\Licenses\LicenseRenewalReminder;
use App\Notifications\Services\ServiceRenewalReminder;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;

/**
 * Renewal reminders: for companies that turned them on, each active service and license that is a reminder day away
 * from expiring is sent to its subscribers, once that day.
 */
class RemindServices extends Command
{
    protected $signature = 'services:remind';

    protected $description = 'Email subscribers about services and licenses that are a reminder day away from expiring';

    public function handle(Tenancy $tenancy): int
    {
        $sent = 0;
        $tenants = Tenant::query()->where(fn ($q) => $q
            ->whereIn('id', Service::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('status', 'active')->whereNotNull('expires_on')->select('tenant_id'))
            ->orWhereIn('id', License::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])->where('status', 'active')->whereNotNull('expires_on')->select('tenant_id')))->get()
            ->filter(fn (Tenant $tenant) => (bool) ($tenant->settings['service_reminders'] ?? false));

        foreach ($tenants as $tenant) {
            $tenancy->run($tenant, function () use ($tenant, &$sent) {
                $days = $tenant->settings['service_reminder_days'] ?? Service::DEFAULT_REMINDER_DAYS;
                $dates = array_map(fn (int $d) => now()->startOfDay()->addDays($d)->toDateString(), $days);

                if ($tenant->hasFeature(Feature::Licenses)) {
                    License::withoutGlobalScope(OrganizationScope::class)->with(['vendor', 'organization', 'subscribers', 'software' => fn ($q) => $q->withoutGlobalScopes([TenantScope::class, OrganizationScope::class])])
                        ->where('status', 'active')->where(fn ($q) => $q->whereNull('term')->orWhere('term', '!=', 'perpetual'))->whereIn('expires_on', $dates)
                        ->where(fn ($q) => $q->whereNull('reminded_on')->orWhere('reminded_on', '<', now()->toDateString()))
                        ->each(function (License $license) use ($tenant, &$sent) {
                            foreach ($license->subscribers->filter->isActive() as $user) {
                                $user->notify(new LicenseRenewalReminder($license, $tenant, $license->organization->name));
                                $sent++;
                            }
                            $license->forceFill(['reminded_on' => now()->toDateString()])->saveQuietly();
                        });
                }
                if (! $tenant->hasFeature(Feature::Services)) {
                    return;
                }

                Service::withoutGlobalScope(OrganizationScope::class)->with(['vendor', 'organization', 'subscribers'])
                    ->where('status', 'active')->whereIn('expires_on', $dates)
                    ->where(fn ($q) => $q->whereNull('reminded_on')->orWhere('reminded_on', '<', now()->toDateString()))
                    ->each(function (Service $service) use ($tenant, &$sent) {
                        foreach ($service->subscribers->filter->isActive() as $user) {
                            $user->notify(new ServiceRenewalReminder($service, $tenant, $service->organization->name));
                            $sent++;
                        }
                        $service->forceFill(['reminded_on' => now()->toDateString()])->saveQuietly();
                    });
            });
        }
        $this->info("Sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
