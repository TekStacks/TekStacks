<?php

namespace App\Auth\SignIn;

use Illuminate\Notifications\Notification;

/**
 * Security mail goes out now, never queued: a stalled queue must not lock
 * anyone out. A failure is reported and returns false so the caller can
 * refuse cleanly.
 */
class SecurityMail
{
    public function send(object $notifiable, Notification $notification): bool
    {
        try {
            $notifiable->notifyNow($notification);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** To an address no account holds any more, such as the old one after an email change. */
    public function sendTo(string $email, Notification $notification): bool
    {
        return $this->send(\Illuminate\Support\Facades\Notification::route('mail', $email), $notification);
    }
}
