<?php

namespace App\Notifications\Channels;

use App\Events\InAppNotificationCreated;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Puts a notification in the person's bell: a user_notifications row from the notification's toInApp(), then a
 * broadcast of the new unread count on their private channel. Any key besides kind, title and body names a target
 * kind and holds the public id of the record it points at (App\Notifications\NotificationTargets). These run inside
 * queued, retried mail jobs after the mail, so a failed save or broadcast is reported and swallowed: a throw would
 * retry the job and send the mail twice. A row that cannot be saved returns null and broadcasts nothing. Anything but
 * a user (an on demand address) is skipped.
 */
class InAppChannel
{
    public const BODY_LENGTH = 200;

    public function send(object $notifiable, Notification $notification): ?UserNotification
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toInApp')) {
            return null;
        }

        /** @var array{kind: string, title: string, body?: ?string} $message plus target kind => public id */
        $message = $notification->toInApp($notifiable);

        $row = new UserNotification;
        try {
            $row->forceFill([
                'tenant_id' => $notifiable->tenant_id,
                'user_id' => $notifiable->getKey(),
                'kind' => $message['kind'],
                'data' => [
                    'title' => $message['title'],
                    'body' => Str::limit(trim((string) ($message['body'] ?? '')), self::BODY_LENGTH - 3, '...'),
                    ...array_filter(array_diff_key($message, array_flip(['kind', 'title', 'body'])), is_string(...)),
                ],
            ])->save();
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        try {
            // event() rather than broadcast(): its pending broadcast fires on destruct, outside this try.
            event(InAppNotificationCreated::for($notifiable));
        } catch (Throwable $e) {
            report($e);
        }

        return $row;
    }
}
