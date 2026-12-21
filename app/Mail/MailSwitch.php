<?php

namespace App\Mail;

/**
 * Whether this install sends mail. A capability of the install, not an edition flag: Community and Cloud read it the
 * same way. The server's configuration sets it, off unless MAIL_ENABLED is true.
 */
final class MailSwitch
{
    public static function on(): bool
    {
        return (bool) config('mail.enabled', false);
    }

    public static function off(): bool
    {
        return ! self::on();
    }
}
