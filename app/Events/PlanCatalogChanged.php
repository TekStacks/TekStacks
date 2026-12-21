<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A plan or one of its prices in the PlanCatalog changed. Whatever shows the plans hears it here, like the marketing
 * site purging its cached pages. The billing package dispatches it; the core never does, since the community edition
 * has no plans.
 *
 * @api
 */
class PlanCatalogChanged
{
    use Dispatchable;
}
