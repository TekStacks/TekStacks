<?php

namespace App\Mail;

/** The core's default: the install's one company sets its mail in Settings (MailSettingsVisibility). */
final class ShowMailSettings implements MailSettingsVisibility
{
    public function shown(): bool
    {
        return true;
    }
}
