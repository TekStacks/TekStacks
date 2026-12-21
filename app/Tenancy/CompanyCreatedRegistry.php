<?php

namespace App\Tenancy;

use App\Models\Organization;
use App\Models\Tenant;
use Closure;

/**
 * What packages set up for each new company and client, whichever way it is made (sign up, company:create, the test
 * factory). A package adds its steps from its service provider's boot():
 *
 *     $this->app->make(CompanyCreatedRegistry::class)
 *         ->creating(fn (Tenant $tenant) => $tenant->widget_code = WidgetCodes::unique())
 *         ->organizationCreating(fn (Organization $organization, bool $client) => ...)
 *         ->created(fn (Tenant $tenant) => SeedWidgets::for($tenant));
 *
 * Steps run in the order they were added.
 *
 * @api
 */
final class CompanyCreatedRegistry
{
    /** @var list<Closure(Tenant): void> */
    private array $creating = [];

    /** @var list<Closure(Organization, bool): void> */
    private array $organizationCreating = [];

    /** @var list<Closure(Tenant): void> */
    private array $created = [];

    /** Runs as the company's row is about to be inserted; it may set the row's columns. */
    public function creating(Closure $step): static
    {
        $this->creating[] = $step;

        return $this;
    }

    /**
     * Runs as an organization's row is about to be inserted, told whether it is a client (false for the company's own
     * organization, the first one it gets); it may set the row's columns.
     */
    public function organizationCreating(Closure $step): static
    {
        $this->organizationCreating[] = $step;

        return $this;
    }

    /** Runs as the new company once its first organization, roles and the core's lists exist. */
    public function created(Closure $step): static
    {
        $this->created[] = $step;

        return $this;
    }

    public function runCreating(Tenant $tenant): void
    {
        foreach ($this->creating as $step) {
            $step($tenant);
        }
    }

    public function runOrganizationCreating(Organization $organization, bool $client): void
    {
        foreach ($this->organizationCreating as $step) {
            $step($organization, $client);
        }
    }

    public function runCreated(Tenant $tenant): void
    {
        app(Tenancy::class)->run($tenant, function () use ($tenant) {
            foreach ($this->created as $step) {
                $step($tenant);
            }
        });
    }
}
