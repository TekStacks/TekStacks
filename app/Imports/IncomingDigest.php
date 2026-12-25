<?php

namespace App\Imports;

use App\Mail\MailSwitch;
use App\Models\User;
use App\Writes\Authorize;

/**
 * The daily email of waiting incoming updates, which a person who reviews them turns off or on for themselves on Incoming updates.
 * Needs incoming.review.
 */
final class IncomingDigest
{
    public function set(User $actor, bool $on): void
    {
        Authorize::to($actor, 'incoming.review');

        $actor->forceFill(['incoming_digest' => $on])->save();
    }

    /** What the digest is called: a daily email, or with mail off a daily reminder in the Inbox. */
    public static function name(): string
    {
        return MailSwitch::off() ? 'daily reminder' : 'daily email';
    }

    /** The button that turns the digest off while $on, else back on. */
    public static function label(bool $on): string
    {
        return $on ? 'Stop '.self::name() : 'Send me a '.self::name();
    }
}
