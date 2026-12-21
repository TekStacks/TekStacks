<?php

namespace App\Support;

use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Lookups keep the tenant scope, so a public id from another company resolves to nothing; the organization scope is
 * lifted.
 */
class PublicIds
{
    /**
     * @param  class-string<Model>  $model
     * @return ($publicId is null ? null : int|null)
     */
    public static function key(string $model, mixed $publicId): ?int
    {
        if (blank($publicId)) {
            return null;
        }

        $key = $model::query()->withoutGlobalScope(OrganizationScope::class)->where('public_id', (string) $publicId)->value((new $model)->getKeyName());

        return $key === null ? null : (int) $key;
    }

    /**
     * The public id for an integer key. A value that is already a public id passes through, so state can be filled
     * from the database or from itself.
     *
     * @param  class-string<Model>  $model
     */
    public static function of(string $model, mixed $key): ?string
    {
        if (blank($key)) {
            return null;
        }
        if (! is_int($key) && ! ctype_digit((string) $key)) {
            return (string) $key;
        }

        return $model::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($key)->value('public_id');
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<int|string>|null  $values
     * @return list<int>
     */
    public static function keys(string $model, ?array $values): array
    {
        if (blank($values)) {
            return [];
        }

        return $model::query()->withoutGlobalScope(OrganizationScope::class)->whereIn('public_id', array_map('strval', $values))
            ->pluck((new $model)->getKeyName())->map(fn ($key) => (int) $key)->all();
    }
}
