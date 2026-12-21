<?php

namespace App\Billing;

use App\Models\Tenant;
use Illuminate\Support\HtmlString;

/** The community edition's PendingPlanChange: no plans, so no change ever waits. */
final class NoPendingPlanChange implements PendingPlanChange
{
    public function clientsBlocked(Tenant $tenant, bool $html = false): string|HtmlString|null
    {
        return null;
    }
}
