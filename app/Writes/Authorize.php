<?php

namespace App\Writes;

use App\Auth\Actor;
use App\Features\FeatureKey;
use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The check every write class makes before it writes: the plan has the feature, and the actor has the permission. A
 * null actor is the system, which the plan still binds. While an undo of an import writes, the permission asked for is
 * imports.run, whatever the write class names.
 */
final class Authorize
{
    /** Whether an undo of an import is writing. */
    private static bool $undoing = false;

    public static function to(?Actor $actor, string $permission, ?FeatureKey $feature = null): void
    {
        if ($feature !== null && ! app(Tenancy::class)->tenant()->hasFeature($feature)) {
            throw new AuthorizationException($feature->label().' is not included in your plan.');
        }

        if ($actor !== null && ! $actor->can(self::$undoing ? 'imports.run' : $permission)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }

    /**
     * Runs the writes of an undo of an import, once the actor is found to have imports.run. Each write class checks
     * imports.run in place of its own permission; the plan's features still bind.
     *
     * @template T
     *
     * @param  Closure(): T  $writes
     * @return T
     *
     * @throws AuthorizationException without imports.run
     */
    public static function asUndo(?Actor $actor, Closure $writes): mixed
    {
        self::to($actor, 'imports.run');
        $before = self::$undoing;
        self::$undoing = true;
        try {
            return $writes();
        } finally {
            self::$undoing = $before;
        }
    }
}
