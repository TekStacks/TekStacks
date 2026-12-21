<?php

namespace App\Features;

/**
 * A feature a plan can include or limit, named by a key that is stored in `plans.features`, `tenants.feature_overrides`
 * and the add-on and feature deletion records. The core's own are the cases of Feature; a package names its own, most
 * simply as a backed enum implementing this, and registers them in FeatureRegistry. FeatureKeyDefaults answers
 * everything but the key, label and isLimit() the way most features want.
 *
 * @api
 */
interface FeatureKey
{
    /** The stored key, at most 40 characters. */
    public string $value { get; }

    public function label(): string;

    /** Whether it is a number (a limit) rather than on or off. */
    public function isLimit(): bool;

    /** Shown beside the switch or number where plans are edited. */
    public function description(): string;

    /** Whether it is enforced yet; one that is not is shown as coming soon and never sold. */
    public function isBuilt(): bool;

    /** Whether a plan may sell it as an add-on: never a limit. */
    public function canBeAddOn(): bool;

    /** Whether the lists of what a plan includes name it. */
    public function isListed(): bool;

    /** The pricing page's noun for a limit: "150 assets". */
    public function pricingNoun(): string;

    /** A limit as the pricing and Billing pages say it, or null for nothing to show. */
    public function limitLine(?int $limit): ?string;

    /** One sentence for the pricing page, or null. */
    public function pricingHint(): ?string;
}
