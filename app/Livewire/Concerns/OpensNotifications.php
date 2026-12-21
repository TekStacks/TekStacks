<?php

namespace App\Livewire\Concerns;

use App\Filament\Action;
use App\Models\UserNotification;
use App\Notifications\Inbox;
use Filament\Notifications\Notification;

/**
 * Opening the signed in person's notifications and marking them all read, shared by the bell and the See all page,
 * both through App\Notifications\Inbox. The component redraws its counts and list in refresh().
 */
trait OpensNotifications
{
    abstract public function refresh(): void;

    /**
     * Opens one of the person's own notifications by its public id: read now, and on to the record it points at. A
     * record deleted or no longer theirs to see keeps them here with its kind's message rather than a 403 or 404.
     */
    public function open(string $notification): void
    {
        $inbox = app(Inbox::class);
        $row = $inbox->markRead(auth()->user(), UserNotification::query()->where('public_id', $notification)->firstOrFail());
        $this->refresh();

        $target = $inbox->targetOf($row);
        if ($target === null) {
            return;
        }
        $record = $inbox->recordFor(auth()->user(), $row);
        if ($record === null) {
            Notification::make()->title($target->unavailable)->warning()->send();

            return;
        }
        $this->redirect($target->url($record));
    }

    /** Offered while anything is unread. */
    protected function markAllRead(): Action
    {
        return Action::make('markAllRead')->label('Mark all as read')->color('gray')
            ->visible(fn () => auth()->user()->unreadInAppNotificationCount() > 0)
            ->action(function () {
                app(Inbox::class)->markAllRead(auth()->user());
                $this->refresh();
            });
    }
}
