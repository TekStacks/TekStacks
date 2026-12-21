<?php

namespace App\Billing;

use App\Features\FeatureKey;
use App\Features\FeatureRegistry;
use Illuminate\Support\Collection;

/**
 * One plan in the PlanCatalog: which features it includes and its limits, its active prices and the
 * add-ons it has on sale. A plan is on the standard track or the MSP track; a per
 * seat plan's price is per team member, billed for at least minSeats.
 *
 * @api
 */
final readonly class CatalogPlan
{
    public const STANDARD = 'standard';

    public const MSP = 'msp';

    /**
     * @param  array<string, mixed>  $features  keyed by feature key: true or false, or a limit
     *                                          (null or blank is unlimited)
     * @param  Collection<int, CatalogPrice>  $prices  its active prices
     * @param  Collection<int, CatalogAddOn>  $addOns  the add-ons it has on sale: offered, with a price
     */
    public function __construct(
        public string $publicId,
        public string $name,
        public string $slug,
        public string $track,
        public ?string $description,
        public bool $perSeat,
        public ?int $minSeats,
        public bool $isActive,
        public bool $isPublic,
        public bool $isContactSales,
        public bool $isFeatured,
        public array $features,
        public Collection $prices,
        public Collection $addOns,
    ) {}

    /** On sale to anyone: active and public. */
    public function onSale(): bool
    {
        return $this->isActive && $this->isPublic;
    }

    public function includes(FeatureKey $feature): bool
    {
        return ! $feature->isLimit() && (bool) ($this->features[$feature->value] ?? false);
    }

    /** Null means unlimited. */
    public function limit(FeatureKey $feature): ?int
    {
        $value = $this->features[$feature->value] ?? null;

        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * The add-on it sells for $feature, the monthly price before the yearly one. Null when it sells none, or when the
     * feature is not built and so not for sale.
     */
    public function soldAddOn(FeatureKey $feature): ?CatalogAddOn
    {
        if (! $feature->isBuilt()) {
            return null;
        }

        return $this->addOns->filter(fn (CatalogAddOn $addOn) => $addOn->feature === $feature)
            ->sortBy(fn (CatalogAddOn $addOn) => $addOn->interval === 'month' ? 0 : 1)->first();
    }

    /** @return Collection<int, CatalogAddOn> one per listed feature it sells and does not include, in feature order */
    public function sellableAddOns(): Collection
    {
        return collect(app(FeatureRegistry::class)->all())->filter(fn (FeatureKey $feature) => $feature->isListed() && ! $this->includes($feature))
            ->map(fn (FeatureKey $feature) => $this->soldAddOn($feature))->filter()->values();
    }
}
