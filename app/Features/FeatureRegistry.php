<?php

namespace App\Features;

use LogicException;
use ValueError;

/**
 * Every feature key the gate knows: the core's Feature cases, then the keys packages register. A package adds its own
 * from its service provider's boot():
 *
 *     $this->app->make(FeatureRegistry::class)->register(...WidgetFeature::cases());
 *
 * A stored key resolves to the same instance every time, so features compare with ===.
 *
 * @api
 */
final class FeatureRegistry
{
    /** @var array<string, FeatureKey> */
    private array $registered = [];

    public function register(FeatureKey ...$features): static
    {
        foreach ($features as $feature) {
            if ($this->find($feature->value) !== null) {
                throw new LogicException("The feature key [{$feature->value}] is already taken.");
            }
            $this->registered[$feature->value] = $feature;
        }

        return $this;
    }

    public function find(string $key): ?FeatureKey
    {
        return Feature::tryFrom($key) ?? $this->registered[$key] ?? null;
    }

    /** @throws ValueError for a key nothing registered, as Feature::from() does */
    public function from(string $key): FeatureKey
    {
        return $this->find($key) ?? throw new ValueError("\"{$key}\" is not a registered feature key.");
    }

    /** @return list<FeatureKey> the core's cases in Feature's order, then the registered keys in the order they came */
    public function all(): array
    {
        return [...Feature::cases(), ...array_values($this->registered)];
    }
}
