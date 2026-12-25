<?php

namespace App\Tenancy;

/**
 * A model that belongs to one of a tenant's organizations but may wait for one: created with `organization_id` set to
 * null on purpose, it keeps none, and the organization scope leaves it out of every single client's reads.
 */
interface OrganizationOptional {}
