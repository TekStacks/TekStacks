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

    private ?Organization $ownOrganization = null;

    /** Reading every client at once: organization owned reads are not filtered. */
    private bool $allOrganizations = false;

    /** Working in a client, whether the company's own records that every client can read are in view. */
    private bool $companysOwn = true;

    public function initialize(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->organization = null;
        $this->ownOrganization = null;
        $this->allOrganizations = false;
        $this->companysOwn = true;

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
        [$previousTenant, $previousOrganization, $previousAll, $previousOwn] = [$this->tenant, $this->organization, $this->allOrganizations, $this->companysOwn];

        $this->initialize($tenant);

        try {
            return $callback();
        } finally {
            [$this->tenant, $this->organization, $this->allOrganizations, $this->companysOwn] = [$previousTenant, $previousOrganization, $previousAll, $previousOwn];
            $this->ownOrganization = null;
            setPermissionsTeamId($previousTenant?->getKey());
        }
    }

    public function end(): void
    {
        $this->tenant = null;
        $this->organization = null;
        $this->ownOrganization = null;
        $this->allOrganizations = false;
        $this->companysOwn = true;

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
     * The organization being worked in: the one chosen in the switcher, or the tenant's first. While every client is read
     * this is still the one to fall back to for anything that is not organization owned.
     */
    public function organization(): Organization
    {
        return $this->organization ??= $this->ownOrganization();
    }

    /** The company's own organization, whichever client is being worked in. */
    public function ownOrganization(): Organization
    {
        return $this->ownOrganization ??= $this->tenant()->defaultOrganization();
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
     * Run a callback in one of this tenant's organizations, then put back the organization, or the reading of every
     * client, set before.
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

    /**
     * Reads every client at once, for work with no page: a job, a command, a feed or an API token that covers every
     * client. Never for a page, where a person always works in one client. Creating organization owned rows is refused
     * until one is chosen.
     */
    public function useAllOrganizations(): void
    {
        $this->tenant();
        $this->allOrganizations = true;
    }

    /** Whether every client is read at once, which is never so on a page. */
    public function viewingAllOrganizations(): bool
    {
        return $this->allOrganizations;
    }

    /** Until the company is set again, working in a client reads that client's records alone, as an API token does. */
    public function withoutCompanysOwn(): void
    {
        $this->companysOwn = false;
    }

    public function readsCompanysOwn(): bool
    {
        return $this->companysOwn;
    }
}
