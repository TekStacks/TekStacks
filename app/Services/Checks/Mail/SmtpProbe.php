<?php

namespace App\Services\Checks\Mail;

use App\Services\Checks\CheckFailed;

/** Opens SMTP connections to mail servers on port 25. */
interface SmtpProbe
{
    /**
     * Connects to port 25 at $address, an address already checked to be public.
     *
     * @throws CheckFailed when the connection did not open, its cause the socket's error when one is known
     */
    public function connect(string $address): SmtpSession;
}
