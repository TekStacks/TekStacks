<?php

namespace App\Mail\Ses;

use App\Models\EmailSuppression;
use App\Models\SentEmail;

/**
 * Applies one SES event (from a configuration set, or a legacy identity
 * notification). A permanent bounce or a complaint suppresses the address;
 * a transient bounce does not. Bounces, complaints and deliveries update the
 * sent message's status. Nothing else happens to the account: the person who
 * sent it sees the bounce and fixes the address.
 */
class SesEventProcessor
{
    /** @return list<string> the addresses suppressed */
    public function process(array $event): array
    {
        $type = $event['eventType'] ?? $event['notificationType'] ?? null;
        $messageId = $event['mail']['messageId'] ?? null;

        return match ($type) {
            'Bounce' => $this->bounce($event, $messageId),
            'Complaint' => $this->complaint($event, $messageId),
            'Delivery' => $this->delivered($event, $messageId),
            default => [],
        };
    }

    /** @return list<string> */
    private function bounce(array $event, ?string $messageId): array
    {
        $bounce = $event['bounce'] ?? [];
        $recipients = array_column($bounce['bouncedRecipients'] ?? [], 'emailAddress');

        if (($bounce['bounceType'] ?? null) !== 'Permanent') {
            return [];
        }

        foreach ($recipients as $email) {
            EmailSuppression::suppress($email, EmailSuppression::BOUNCE, 'Permanent/'.($bounce['bounceSubType'] ?? 'General'), $event);
        }

        $this->mark($messageId, $recipients, SentEmail::BOUNCED);

        return array_map('strtolower', $recipients);
    }

    /** @return list<string> */
    private function complaint(array $event, ?string $messageId): array
    {
        $complaint = $event['complaint'] ?? [];
        $recipients = array_column($complaint['complainedRecipients'] ?? [], 'emailAddress');

        foreach ($recipients as $email) {
            EmailSuppression::suppress($email, EmailSuppression::COMPLAINT, $complaint['complaintFeedbackType'] ?? 'other', $event);
        }

        $this->mark($messageId, $recipients, SentEmail::COMPLAINED);

        return array_map('strtolower', $recipients);
    }

    /** @return list<string> */
    private function delivered(array $event, ?string $messageId): array
    {
        $this->mark($messageId, $event['delivery']['recipients'] ?? [], SentEmail::DELIVERED, onlyFrom: SentEmail::SENT);

        return [];
    }

    /** @param list<string> $recipients */
    private function mark(?string $messageId, array $recipients, string $status, ?string $onlyFrom = null): void
    {
        if ($messageId === null || $recipients === []) {
            return;
        }

        SentEmail::where('ses_message_id', $messageId)
            ->whereIn('email', array_map('strtolower', $recipients))
            ->when($onlyFrom, fn ($q) => $q->where('status', $onlyFrom))
            ->get()
            ->each(fn (SentEmail $sent) => $sent->update(['status' => $status, 'status_at' => now()]));
    }
}
