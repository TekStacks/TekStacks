<?php

namespace App\Notifications\Imports;

use App\Imports\IncomingDigest;
use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The daily email to a person with incoming.review while incoming updates are waiting, with how many came from each source. */
class IncomingUpdatesWaiting extends Notification implements KeptInInbox
{
    use Greets;

    /** @param  array<string, int>  $counts  waiting updates by source name */
    public function __construct(public readonly array $counts, public readonly Tenant $tenant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = array_sum($this->counts);
        $mail = (new MailMessage)
            ->subject(trans_choice(':count incoming update is waiting|:count incoming updates are waiting', $total))
            ->greeting($this->greet($notifiable))
            ->line(trans_choice('This incoming update is waiting for review at :company:|These incoming updates are waiting for review at :company:', $total, ['company' => $this->tenant->name]));

        foreach ($this->counts as $source => $count) {
            $mail->line("- {$source}: {$count}");
        }

        $mail->action('Open Incoming updates', $this->tenant->url('/incoming-updates'));
        if ($this->tenant->managesClients()) {
            $mail->line('This counts every client. Choose All clients at the top to see where they are. Apply or reject those marked No client there; for the rest, pick their client.');
        }

        return $mail
            ->line('To stop this '.IncomingDigest::name().', open Incoming updates and choose '.IncomingDigest::label(true).'.');
    }
}
