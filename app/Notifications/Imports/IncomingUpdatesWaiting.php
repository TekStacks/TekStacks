<?php

namespace App\Notifications\Imports;

use App\Imports\IncomingDigest;
use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily email to a person with incoming.review while incoming updates are waiting: how many came from each source
 * or, in a company that manages clients, how many wait for each client, by source.
 */
class IncomingUpdatesWaiting extends Notification implements KeptInInbox
{
    use Greets;

    /**
     * @param  array<string, int>  $counts  waiting updates by source name
     * @param  list<array{client: ?string, counts: array<string, int>}>  $clients  the same updates by the client they
     *                                                                             wait for, null for none
     */
    public function __construct(public readonly array $counts, public readonly Tenant $tenant, public readonly array $clients = []) {}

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

        foreach ($this->clients as ['client' => $client, 'counts' => $counts]) {
            $sources = implode(', ', array_map(fn (string $source, int $count) => "{$source}: {$count}", array_keys($counts), $counts));
            $mail->line('- '.($client ?? 'No client').': '.array_sum($counts)." ({$sources})");
        }
        foreach ($this->clients === [] ? $this->counts : [] as $source => $count) {
            $mail->line("- {$source}: {$count}");
        }

        $mail->action('Open Incoming updates', $this->tenant->url('/incoming-updates'));
        if ($this->clients !== []) {
            $mail->line('Pick a client at the top of the page to review its updates.'
                .(in_array(null, array_column($this->clients, 'client'), true) ? ' Those with no client wait until their connection\'s client is picked on the Sources page.' : ''));
        }

        return $mail
            ->line('To stop this '.IncomingDigest::name().', open Incoming updates and choose '.IncomingDigest::label(true).'.');
    }
}
