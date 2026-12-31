<?php

namespace App\Notifications\Assets;

use App\Inbox\KeptInInbox;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** What is a reminder day away, one line each, naming the client in a company that manages clients. */
class EquipmentDatesReminder extends Notification implements KeptInInbox
{
    use Greets;

    /** @param  Collection<int, array{date: Carbon, kind: string, title: string, record: Model}>  $entries */
    public function __construct(public readonly Collection $entries, public readonly Tenant $tenant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = $this->entries->count();
        $mail = (new MailMessage)
            ->subject(trans_choice('A warranty or end of life date is coming up|:count warranty and end of life dates are coming up', $count))
            ->greeting($this->greet($notifiable))
            ->line(trans_choice('This date is coming up at '.$this->tenant->name.':|These dates are coming up at '.$this->tenant->name.':', $count));

        foreach ($this->entries as $entry) {
            $days = (int) today()->diffInDays($entry['date']);
            $client = $this->tenant->managesClients() ? ' for '.$entry['record']->organization->name : '';
            $mail->line('- '.$entry['title'].$client.', '.$entry['date']->toFormattedDateString().' ('.trans_choice('in :count day|in :count days', $days).')');
        }

        return $mail->action('Open Renewals', $this->tenant->url('/renewals'))
            ->line('You asked for these on the Renewals page. To stop, open it and choose Stop reminding me.');
    }
}
