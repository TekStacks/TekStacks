<?php

namespace App\Auth;

/**
 * Someone from the platform's own staff (TekStacks support) acting for a company. The platform's side checks what they
 * may do, never a company permission; the company sees them named as the platform, and the activity log records them
 * as the `admin` actor type.
 */
interface PlatformStaff extends Actor
{
    /**
     * Session key that is true in a staff session that signed in with a passkey.
     *
     * @api
     */
    public const PASSKEY_SESSION_KEY = 'admin.signed_in_with_passkey';
}
