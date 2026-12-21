<?php

namespace App\Notifications;

use App\Inbox\KeptInInbox;
use App\Models\DataExport;
use App\Notifications\Concerns\Greets;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DataExportReady extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(public readonly DataExport $export) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->export->tenant;

        return (new MailMessage)
            ->subject("{$tenant->name}: your data export is ready")
            ->greeting($this->greet($notifiable))
            ->line("The export of {$tenant->name} is ready: a zip of CSV files, one per kind of record. Uploaded files are not included.")
            ->action('Download the export', $tenant->url('/settings/data-export'))
            ->line('You will be asked to sign in. The download is deleted on '.$this->export->expires_at->toFormattedDateString().'.');
    }
}
