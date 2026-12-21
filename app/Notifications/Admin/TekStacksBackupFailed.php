<?php

namespace App\Notifications\Admin;

use App\Inbox\KeptInInbox;
use App\Notifications\Channels\InAppChannel;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To site admins (AdminSide) when tekstacks:backup fails, nightly or run by hand: on a self-hosted install, the
 * company's Admins. By mail, or in the Inbox with mail off, and in the bell.
 */
class TekStacksBackupFailed extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', InAppChannel::class];
    }

    /** @return array{kind: string, title: string, body: string} */
    public function toInApp(object $notifiable): array
    {
        return ['kind' => 'backup_failed', 'title' => 'The backup failed', 'body' => 'What went wrong: '.$this->reason];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('The backup failed')
            ->greeting($this->greet($notifiable))
            ->line('TekStacks could not make its backup archive, so the newest backup is older than you expect.')
            ->line('What went wrong: '.$this->reason)
            ->line('Run php artisan tekstacks:backup on the server to see the error again.');
    }
}
