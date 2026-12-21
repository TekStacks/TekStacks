<?php

namespace App\Billing;

use App\Features\FeatureKey;

/**
 * A feature a plan in the PlanCatalog sells as an add-on, at one price for one interval.
 *
 * @api
 */
final readonly class CatalogAddOn
{
    public function __construct(
        public FeatureKey $feature,
        public string $interval,
        public int $cents,
    ) {}

    /** "$10 a month" */
    public function display(): string
    {
        return CatalogPrice::dollars($this->cents).' a '.$this->interval;
    }
}
