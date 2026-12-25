<?php

namespace App\Services\Checks\Mail;

use Fiber;

/**
 * The point where an SMTP test waiting on its server lets the tests of the other servers run. The tests of one mail
 * check run side by side, each in a fiber, and the scheduler answers each wait with whether that test still has time.
 */
final class SmtpWait
{
    /** What the scheduler resumes a test with once its time is up. */
    public const TIMED_OUT = 'timed out';

    /** Waits a moment for the server; false once this test's time is up, when it must stop waiting. */
    public static function turn(): bool
    {
        if (Fiber::getCurrent() === null) {
            usleep(5000);

            return true;
        }

        return Fiber::suspend() !== self::TIMED_OUT;
    }
}
