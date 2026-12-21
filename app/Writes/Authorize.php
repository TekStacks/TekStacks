<?php

namespace App\Writes;

use App\Auth\Actor;
use App\Features\FeatureKey;
use App\Tenancy\Tenancy;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The check every write class makes before it writes: the plan has the feature, and the actor has the permission. A
 * null actor is the system, which the plan still binds.
 */
final class Authorize
{
    public static function to(?Actor $actor, string $permission, ?FeatureKey $feature = null): void
    {
        if ($feature !== null && ! app(Tenancy::class)->tenant()->hasFeature($feature)) {
            throw new AuthorizationException($feature->label().' is not included in your plan.');
        }

        if ($actor !== null && ! $actor->can($permission)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }
}
