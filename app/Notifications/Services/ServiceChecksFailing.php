<?php

namespace App\Notifications\Services;

use App\Inbox\KeptInInbox;
use App\Models\Service;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use App\Support\RecordLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the people a service's renewal reminders reach that its checks have failed several times in a row. */
class ServiceChecksFailing extends Notification implements KeptInInbox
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
        $mail = (new MailMessage)
            ->subject('Checks failing: '.$service->name)
            ->greeting($this->greet($notifiable))
            ->line("The last {$service->check_failures} checks of {$service->name} ({$service->kindLabel()}) for {$this->client} could not read its expiry.");

        if ($service->check_problem) {
            $mail->line('The last check said: '.$service->check_problem);
        }
        $mail->line($service->expires_on
            ? 'The date kept on the record is '.$service->expires_on->toFormattedDateString().'.'
            : 'The record has no expiry date.');

        return $mail->action('Open the service', RecordLink::for($this->tenant, $service))
            ->line($this->listed
                ? "You are on {$this->whose} list for renewal reminders. An Admin can change it in Settings, Renewal reminders."
                : "You are on this service's reminder list. To stop, open it and choose Stop reminding me.");
    }
}
