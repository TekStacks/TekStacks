<?php

namespace App\Listeners;

use App\Models\SentEmail;
use App\Tenancy\Tenancy;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

/**
 * Records each message as it goes out, one row per recipient, with the SES
 * message id so bounce and delivery events can find it. Best effort: a
 * failure here never fails the send. Found by event discovery.
 */
class LogSentEmail
{
    public function handle(MessageSent $event): void
    {
        try {
            $message = $event->message;
            $tenancy = app(Tenancy::class);
            $headers = $message->getHeaders();
            $sesId = $headers->has('X-SES-Message-ID') ? $headers->get('X-SES-Message-ID')->getBodyAsString() : null;

            foreach ([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()] as $address) {
                SentEmail::create([
                    'tenant_id' => $tenancy->initialized() ? $tenancy->tenant()->getKey() : null,
                    'email' => strtolower($address->getAddress()),
                    'subject' => mb_substr((string) $message->getSubject(), 0, 255),
                    'ses_message_id' => $sesId,
                    'status' => SentEmail::SENT,
                    'sent_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not record a sent email', ['error' => $e->getMessage()]);
        }
    }
}
