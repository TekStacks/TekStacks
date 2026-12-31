<?php

namespace App\Notifications\Services;

use App\Inbox\KeptInInbox;
use App\Models\Service;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use App\Support\RecordLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ServiceRenewalReminder extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly Service $service, public readonly Tenant $tenant, public readonly string $client, public readonly bool $listed = false, public readonly string $whose = "your company's") {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $service = $this->service;
        $date = $service->expires_on->toFormattedDateString();
        $mail = (new MailMessage)
            ->subject(($service->auto_renew ? 'Renews ' : 'Expires ').$date.': '.$service->name)
            ->greeting($this->greet($notifiable))
            ->line("{$service->name} ({$service->kindLabel()}) for {$this->client} ".($service->auto_renew ? 'renews automatically' : 'expires')." on {$date}, ".trans_choice('in :count day|in :count days', $service->daysLeft()).'.');

        if ($service->vendor) {
            $mail->line('It was bought from '.$service->vendor->name.($service->account_number ? ", account {$service->account_number}" : '').'.');
        }
        if ($service->auto_renew) {
            $mail->line('Check that the payment method on file is current.');
        }

        return $mail->action('Open the service', RecordLink::for($this->tenant, $service))
            ->line($this->listed
                ? "You are on {$this->whose} list for renewal reminders. An Admin can change it in Settings, Renewal reminders."
                : "You are on this service's reminder list. To stop, open it and choose Stop reminding me.");
    }
}
