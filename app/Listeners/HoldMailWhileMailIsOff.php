<?php

namespace App\Listeners;

use App\Inbox\InboxMessages;
use App\Mail\MailSwitch;
use Illuminate\Mail\Events\MessageSending;

/**
 * The one gate every outgoing mail passes: with the install's mail off, nothing is sent, whether it is a notification,
 * a mailable or a direct send. Flows take their no-mail way before they get here; a notice or reminder goes to the
 * recipient's Inbox instead (App\Inbox\InboxMessages::keep). Found by event discovery.
 */
class HoldMailWhileMailIsOff
{
    /**
     * False stops the message; null lets the next listener decide (the mailer halts on the first answer that is not
     * null).
     */
    public function handle(MessageSending $event): ?false
    {
        if (MailSwitch::on()) {
            return null;
        }
        app(InboxMessages::class)->keep($event);

        return false;
    }
}
