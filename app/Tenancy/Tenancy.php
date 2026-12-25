<?php

namespace App\Tenancy;

use App\Models\Organization;
use App\Models\Tenant;
use LogicException;

/**
 * The tenant and organization the current request or job is acting for.
 *
 * Set once by ResolveTenant from the host. Nothing reads a tenant from user input: the host decides, and everything
 * tenant owned is scoped from here.
 */
class Tenancy
{
    private ?Tenant $tenant = null;

    private ?Organization $organization = null;

    /** Viewing every client at once: organization owned reads are not filtered. */
    private bool $allOrganizations = false;

    public function initialize(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->organization = null;
        $this->allOrganizations = false;

        // Roles and permission checks are per tenant (laravel-permission teams).
        setPermissionsTeamId($tenant->getKey());
    }

    /**
     * Run a callback as a tenant, then restore whatever was set before. For queued jobs, commands and sign up, which
     * have no host to resolve from.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        [$previousTenant, $previousOrganization, $previousAll] = [$this->tenant, $this->organization, $this->allOrganizations];

        $this->initialize($tenant);

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->organization, $this->allOrganizations] = [$previousTenant, $previousOrganization, $previousAll];
            setPermissionsTeamId($previousTenant?->getKey());
        }
    }

    public function end(): void
    {
        $this->tenant = null;
        $this->organization = null;
        $this->allOrganizations = false;

        setPermissionsTeamId(null);
    }

    public function initialized(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new LogicException('No tenant has been resolved for this request.');
    }

    /**
     * The organization being worked in: the one chosen in the switcher, or the tenant's first. In all clients mode this
     * is still the one to fall back to for anything that is not organization owned.
     */
    public function organization(): Organization
    {
        return $this->organization ??= $this->tenant()->defaultOrganization();
    }

    /** Work in one of this tenant's organizations. Refuses another tenant's. */
    public function useOrganization(Organization $organization): void
    {
        if ((int) $organization->tenant_id !== (int) $this->tenant()->getKey()) {
            throw new LogicException('That organization belongs to another tenant.');
        }

        $this->organization = $organization;
        $this->allOrganizations = false;
    }

    /**
     * Run a callback in one of this tenant's organizations, then put back the organization, or all clients, in view
     * before.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function inOrganization(Organization $organization, callable $callback): mixed
    {
        [$previous, $previousAll] = [$this->organization, $this->allOrganizations];
        $this->useOrganization($organization);

        try {
            return $callback();
        } finally {
            [$this->organization, $this->allOrganizations] = [$previous, $previousAll];
        }
    }

    /** See every client at once. Creating organization owned rows is refused until one is chosen. */
    public function useAllOrganizations(): void
    {
        $this->tenant();
        $this->allOrganizations = true;
    }

    public function viewingAllOrganizations(): bool
    {
        return $this->allOrganizations;
    }
}
