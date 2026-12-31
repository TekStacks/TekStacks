<?php

namespace App\Notifications\Licenses;

use App\Inbox\KeptInInbox;
use App\Models\License;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use App\Support\RecordLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LicenseRenewalReminder extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly License $license, public readonly Tenant $tenant, public readonly string $client, public readonly bool $listed = false, public readonly string $whose = "your company's") {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $license = $this->license;
        $date = $license->expires_on->toFormattedDateString();
        $mail = (new MailMessage)
            ->subject(($license->auto_renew ? 'Renews ' : 'Expires ').$date.': '.$license->label())
            ->greeting($this->greet($notifiable))
            ->line("{$license->label()} for {$this->client} ".($license->auto_renew ? 'renews automatically' : 'expires')." on {$date}, ".trans_choice('in :count day|in :count days', $license->daysLeft()).'.')
            ->line($license->seats === null
                ? ($license->assignments_count ?? $license->assignments()->count()).' seats in use.'
                : $license->seatLine().' seats in use.');

        if ($license->vendor) {
            $mail->line('It was bought from '.$license->vendor->name.($license->order_number ? ", order {$license->order_number}" : '').'.');
        }

        return $mail->action('Open the license', RecordLink::for($this->tenant, $license))
            ->line($this->listed
                ? "You are on {$this->whose} list for renewal reminders. An Admin can change it in Settings, Renewal reminders."
                : "You are on this license's reminder list. To stop, open it and choose Stop reminding me.");
    }
}
