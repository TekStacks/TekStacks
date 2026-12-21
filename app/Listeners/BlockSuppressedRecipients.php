<?php

namespace App\Listeners;

use App\Models\EmailSuppression;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;

/**
 * The last check before anything leaves: a message to a suppressed address
 * is not sent at all, which protects the SES sending reputation every
 * account shares. All or nothing per message; TekStacks mails one person at
 * a time. Found by event discovery.
 */
class BlockSuppressedRecipients
{
    /** False stops the message; null lets the next listener decide (the mailer halts on the first answer that is not null). */
    public function handle(MessageSending $event): ?false
    {
        $message = $event->message;

        foreach ([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()] as $address) {
            if (EmailSuppression::isSuppressed($address->getAddress())) {
                Log::info('Mail not sent to a suppressed address', ['subject' => $message->getSubject()]);

                return false;
            }
        }

        return null;
    }
}
