<?php

namespace Database\Factories;

use App\Actions\SeedTenantChecklists;
use App\Actions\SeedTenantRoles;
use App\Actions\SeedTenantStatuses;
use App\Models\Organization;
use App\Models\Tenant;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::limit(Str::slug($name), 30, '').'-'.Str::lower(Str::random(4)),
        ];
    }

    /**
     * Every real tenant has a first organization named after it and the four
     * built in roles.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Tenant $tenant) {
            // As the new tenant, the way sign up does it, so this also works
            // while another tenant is the current one.
            app(Tenancy::class)->run($tenant, fn () => Organization::factory()->create([
                'tenant_id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => Str::slug($tenant->name),
            ]));

            app(SeedTenantRoles::class)($tenant);
            app(SeedTenantStatuses::class)($tenant);
            app(SeedTenantChecklists::class)($tenant);
            app(CompanyCreatedRegistry::class)->runCreated($tenant);
        });
    }
}
