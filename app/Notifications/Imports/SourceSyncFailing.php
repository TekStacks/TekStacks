<?php

namespace App\Notifications\Imports;

use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a person who manages sources that a connection's syncs have failed several times in a row, with why the last one failed. */
class SourceSyncFailing extends Notification implements KeptInInbox
{
    use Greets;

    /**
     * @param  string  $connection  the connection's name
     * @param  string  $source  the name of its source
     * @param  int  $failures  how many syncs in a row have failed
     * @param  string  $error  why the last one failed, with no credential in it
     */
    public function __construct(public readonly string $connection, public readonly string $source, public readonly int $failures, public readonly string $error, public readonly Tenant $tenant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Syncs failing: '.$this->connection)
            ->greeting($this->greet($notifiable))
            ->line("The last {$this->failures} syncs of {$this->connection} ({$this->source}) failed.")
            ->line('The last one said: '.$this->error)
            ->line('Open Sources to see the connection. If its key was revoked or changed, delete the connection and add it again with the new key. Otherwise choose Sync now.')
            ->action('Open Sources', $this->tenant->url('/settings/sources'))
            ->line("You are told because you manage sources at {$this->tenant->name}. You hear again only after a sync succeeds and then fails three times in a row.");
    }
}
