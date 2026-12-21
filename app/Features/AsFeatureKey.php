<?php

namespace App\Features;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** A `feature` column holding any registered key: read as its Feature case or package key, stored as the key. */
final class AsFeatureKey implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?FeatureKey
    {
        return $value === null ? null : app(FeatureRegistry::class)->from($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof FeatureKey => $value->value,
            default => app(FeatureRegistry::class)->from($value)->value,
        };
    }
}
