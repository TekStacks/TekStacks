<?php

namespace App\Notifications;

use App\Models\UserNotification;

/**
 * The kinds of record in-app notifications point at. A module adds its own kinds from its service provider's boot():
 *
 *     $this->app->make(NotificationTargets::class)->add(new NotificationTarget('widget', find: ..., url: ...,
 *         unavailable: 'That widget is no longer available.'));
 *
 * @api
 */
final class NotificationTargets
{
    /** @var array<string, NotificationTarget> */
    private array $targets = [];

    public function add(NotificationTarget $target): static
    {
        $this->targets[$target->kind] = $target;

        return $this;
    }

    /** The registered kind $notification points at, or null when it points at none (or its module is not installed). */
    public function of(UserNotification $notification): ?NotificationTarget
    {
        foreach ($this->targets as $kind => $target) {
            if ($notification->targetId($kind) !== null) {
                return $target;
            }
        }

        return null;
    }
}
