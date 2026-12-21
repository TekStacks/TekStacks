<?php

namespace App\Actions;

use App\Assets\Lifecycle;
use App\Audit\Audit;
use App\Auth\Permissions;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sign up: the tenant, its first organization and its first Admin, created
 * together so there is never a tenant without an organization or an admin.
 * When no company is given, the person's own name is used for both. There is
 * no owner. Packages set up the rest of the company on
 * CompanyCreatedRegistry (the billing package its status and billing email).
 * `verified` is for demo:seed and company:create: the Admin starts verified
 * and no verification mail is sent.
 */
class CreateTenant
{
    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly SeedTenantRoles $seedRoles,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, company: ?string, subdomain: string, timezone?: string, manages_clients?: bool, trial_plan?: ?string, verified?: bool}  $input
     */
    public function __invoke(array $input): User
    {
        $name = trim($input['company'] ?? '') ?: trim($input['name']);

        $user = DB::transaction(function () use ($input, $name) {
            $tenant = Tenant::create(['slug' => $input['subdomain'], 'name' => $name, 'timezone' => $input['timezone'] ?? 'UTC']);
            // Suggested lifetimes, so the end of life list works from day one; changed in Settings.
            $tenant->forceFill(['settings' => [...($tenant->settings ?? []), 'lifecycle_years' => Lifecycle::suggestedYears(), 'trial_plan' => $input['trial_plan'] ?? null]])->save();
            $tenant->forceFill(['manages_clients' => (bool) ($input['manages_clients'] ?? false)])->save();

            return $this->tenancy->run($tenant, function () use ($tenant, $input, $name) {
                Organization::create(['name' => $name, 'slug' => Str::slug($name) ?: $tenant->slug]);

                $user = User::create([
                    'name' => trim($input['name']),
                    'email' => Str::lower(trim($input['email'])),
                    'password' => $input['password'],
                ]);
                if ($input['verified'] ?? false) {
                    // Before the created step, so packages see an Admin who is verified already.
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                ($this->seedRoles)($tenant);
                app(SeedTenantStatuses::class)($tenant);
                app(SeedTenantChecklists::class)($tenant);
                app(CompanyCreatedRegistry::class)->runCreated($tenant);
                $user->assignRole(Permissions::ADMIN);

                Audit::record('auth', 'signed_up', $user);

                return $user;
            });
        });

        if ($input['verified'] ?? false) {
            return $user;
        }

        $this->tenancy->run($user->tenant, fn () => $user->sendEmailVerificationNotification());

        return $user;
    }
}
