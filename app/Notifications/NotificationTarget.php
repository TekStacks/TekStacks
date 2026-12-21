<?php

namespace App\Notifications;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of record an in-app notification can point at, registered in NotificationTargets. A notification stores the
 * record's public id in its data under the kind's name. The kind says how to find the record, whether a person may
 * still see it (their `view` policy unless told otherwise), its URL, and what to say when it is gone or hidden.
 *
 * @api
 */
final class NotificationTarget
{
    /**
     * @param  Closure(string): ?Model  $find  the record by its public id, in the current company
     * @param  Closure(Model): string  $url  where opening the notification goes
     * @param  null|Closure(User, Model): bool  $visible  whether the person may still see it
     */
    public function __construct(
        public readonly string $kind,
        private readonly Closure $find,
        private readonly Closure $url,
        public readonly string $unavailable,
        private readonly ?Closure $visible = null,
    ) {}

    /** Null when the record is gone or hidden from $by, never saying which. */
    public function resolve(User $by, string $id): ?Model
    {
        $record = ($this->find)($id);
        if ($record === null) {
            return null;
        }

        return ($this->visible ?? fn (User $by, Model $record) => $by->can('view', $record))($by, $record) ? $record : null;
    }

    public function url(Model $record): string
    {
        return ($this->url)($record);
    }
}
