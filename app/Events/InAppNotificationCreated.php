<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells a person's bell it has something new, on their own users.{public_id} channel. The payload is the unread count
 * only: the bell reads the notifications themselves from the app, so nothing about a ticket travels through Reverb.
 */
class InAppNotificationCreated implements ShouldBroadcastNow
{
    public function __construct(public readonly string $userPublicId, public readonly int $unread) {}

    public static function for(User $user): self
    {
        return new self($user->public_id, $user->unreadInAppNotificationCount());
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('users.'.$this->userPublicId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** @return array{unread: int} */
    public function broadcastWith(): array
    {
        return ['unread' => $this->unread];
    }
}
