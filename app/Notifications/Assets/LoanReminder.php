<?php

namespace App\Notifications\Assets;

use App\Inbox\KeptInInbox;
use App\Models\AssetCustody;
use App\Models\Tenant;
use App\Notifications\Concerns\Greets;
use App\Support\RecordLink;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A loan due back tomorrow or overdue. The borrower is asked to bring it back; whoever lent it is told, with a link to
 * the equipment.
 */
class LoanReminder extends Notification implements KeptInInbox
{
    use Greets;

    public function __construct(
        public readonly AssetCustody $custody,
        public readonly Tenant $tenant,
        public readonly bool $toBorrower,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $custody = $this->custody;
        $asset = $custody->asset;
        $what = $asset->displayName();
        $due = $custody->due_back_on->toFormattedDateString();
        $overdue = $custody->isOverdue();
        $borrower = $custody->employee?->name ?? 'the borrower';

        if ($this->toBorrower) {
            $mail = (new MailMessage)
                ->subject(($overdue ? 'Overdue since ' : 'Due back tomorrow, ').$due.": {$what}")
                ->greeting($this->greet($custody->employee ?? $notifiable))
                ->line($overdue
                    ? "The {$what} you borrowed from {$this->tenant->name} was due back on {$due}. Return it to IT as soon as you can."
                    : "The {$what} you borrowed from {$this->tenant->name} is due back tomorrow, {$due}.");
            if (filled($custody->accessories)) {
                $mail->line('Bring back what went with it: '.implode(', ', $custody->accessories).'.');
            }

            return $mail->line('Need it longer? Ask IT to extend the due date.');
        }

        return (new MailMessage)
            ->subject(($overdue ? 'Overdue loaner: ' : 'Loaner due back tomorrow: ')."{$what} with {$borrower}")
            ->greeting($this->greet($notifiable))
            ->line($overdue
                ? "The {$what} you lent to {$borrower} was due back on {$due} and has not been checked in."
                : "The {$what} you lent to {$borrower} is due back tomorrow, {$due}.")
            ->line($custody->employee?->email ? "They were reminded at {$custody->employee->email}." : 'They have no email address on file, so they were not reminded.')
            ->action('Open the equipment', RecordLink::for($this->tenant, $asset));
    }
}
