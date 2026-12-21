<?php

namespace App\Features;

/**
 * The usual answers for a FeatureKey: built, listed, sold as an add-on unless it is a limit, with no description or
 * pricing hint, and a limit said as "Unlimited gadgets" or "5 gadgets". An enum overrides what it says differently.
 *
 * @api
 */
trait FeatureKeyDefaults
{
    public function description(): string
    {
        return '';
    }

    public function isBuilt(): bool
    {
        return true;
    }

    public function canBeAddOn(): bool
    {
        return ! $this->isLimit();
    }

    public function isListed(): bool
    {
        return true;
    }

    public function pricingNoun(): string
    {
        return strtolower($this->label());
    }

    public function limitLine(?int $limit): ?string
    {
        return $limit === null ? 'Unlimited '.$this->pricingNoun()
            : number_format($limit).' '.($limit === 1 ? rtrim($this->pricingNoun(), 's') : $this->pricingNoun());
    }

    public function pricingHint(): ?string
    {
        return null;
    }
}
