<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells a person's mail icon their Inbox has something new, on their own users.{public_id} channel, as
 * InAppNotificationCreated tells the bell. The payload is the unread count only: nothing of the message travels.
 */
class InboxMessageKept implements ShouldBroadcastNow
{
    public function __construct(public readonly string $userPublicId, public readonly int $unread) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('users.'.$this->userPublicId)];
    }

    public function broadcastAs(): string
    {
        return 'inbox.changed';
    }

    /** @return array{unread: int} */
    public function broadcastWith(): array
    {
        return ['unread' => $this->unread];
    }
}
