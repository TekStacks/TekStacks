<?php

namespace App\Billing;

use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Support\HtmlString;

/**
 * A plan change waiting for the company's renewal, as the Clients package asks about it: no client is added
 * while a move to a plan without clients waits. The core's default is the community edition, where there are
 * no plans to change, so nothing ever blocks; the billing package binds its plan changes.
 *
 * @api
 */
#[Bind(NoPendingPlanChange::class)]
interface PendingPlanChange
{
    /**
     * Why no client can be added now, in words for the company, with plan names bold when $html; null when nothing
     * blocks.
     */
    public function clientsBlocked(Tenant $tenant, bool $html = false): string|HtmlString|null;
}
