<?php

namespace App\Network\Concerns;

use App\Audit\Audit;
use App\Auth\Actor;
use App\Features\Feature;
use App\Tenancy\OrganizationScope;
use App\Writes\Authorize;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** What every network write class shares: network.manage and the plan's network. */
trait WritesNetwork
{
    private function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'network.manage', Feature::Network);
    }

    /**
     * A rule: the integer key names a record of $model in client $organizationId.
     *
     * @param  class-string<Model>  $model
     */
    private static function inClient(string $model, int $organizationId, string $message): Closure
    {
        return fn (string $attribute, mixed $value, Closure $fail) => $model::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)->whereKey($value)->exists() || $fail($message);
    }

    /**
     * A rule: the public id names a record of $model in client $organizationId.
     *
     * @param  class-string<Model>  $model
     */
    private static function publicIdInClient(string $model, int $organizationId, string $message): Closure
    {
        return fn (string $attribute, mixed $value, Closure $fail) => $model::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)->where('public_id', (string) $value)->exists() || $fail($message);
    }

    /**
     * The location keys a write names, without blanks or repeats; null when it names none, so the record keeps its own.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>|null
     */
    private static function locationIds(array $data): ?array
    {
        if (! array_key_exists('location_ids', $data)) {
            return null;
        }

        return array_values(array_unique(array_map('intval', array_filter((array) $data['location_ids'], filled(...)))));
    }

    /** Logs where a VLAN or subnet moved, as location names, when it moved. */
    private static function logLocations(Model $subject, string $from, string $to): void
    {
        if ($from !== $to) {
            Audit::record(Str::snake(class_basename($subject)), 'locations_changed', $subject, ['from' => $from, 'to' => $to]);
        }
    }
}
