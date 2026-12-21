<?php

namespace App\Notifications;

use App\Audit\Audit;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * A person's bell: marking their own notifications read and finding the record each points at. No permission or plan
 * feature: a person only ever reads and marks their own, as with link stars (App\Links\Links). Another person's
 * notification is not found, so a guessed public id is a 404.
 */
final class Inbox
{
    public function __construct(private readonly NotificationTargets $targets) {}

    public function markRead(User $by, UserNotification $notification): UserNotification
    {
        if ((int) $notification->user_id !== (int) $by->getKey() || (int) $notification->tenant_id !== (int) $by->tenant_id) {
            throw (new ModelNotFoundException)->setModel(UserNotification::class, [$notification->public_id]);
        }
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $notification;
    }

    public function targetOf(UserNotification $notification): ?NotificationTarget
    {
        return $this->targets->of($notification);
    }

    /**
     * Null when it has none, was deleted, is outside their view or they lost permission: callers cannot tell which, so
     * nothing about the record is revealed.
     */
    public function recordFor(User $by, UserNotification $notification): ?Model
    {
        $target = $this->targetOf($notification);

        return $target?->resolve($by, (string) $notification->targetId($target->kind));
    }

    /** Marks every unread notification of $by's read in one update, recorded once with how many; nothing when none. */
    public function markAllRead(User $by): int
    {
        $count = UserNotification::query()->where('user_id', $by->getKey())->whereNull('read_at')->update(['read_at' => now()]);
        if ($count > 0) {
            Audit::record('user_notification', 'all_read', $by, ['count' => $count]);
        }

        return $count;
    }
}
