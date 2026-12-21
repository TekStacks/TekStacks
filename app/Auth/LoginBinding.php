<?php

namespace App\Auth;

use Illuminate\Support\Str;

/**
 * Ties a sign in that leaves the company's host (to a sign in provider, or to tekstacks.com for a passkey) to the
 * browser that started it: a random value kept in this host's session goes along, and the login ticket that comes back
 * only signs in a browser holding it. Without it, someone could send their own finished sign in link to a colleague,
 * who would then be working in the sender's account.
 */
final class LoginBinding
{
    private const KEY = 'login.bind';

    public static function start(): string
    {
        $bind = Str::random(40);
        session()->put(self::KEY, $bind);

        return $bind;
    }

    /** Whether this browser started the sign in that $bind came back with, once. */
    public static function matches(mixed $bind): bool
    {
        $mine = session()->pull(self::KEY);

        return is_string($mine) && is_string($bind) && hash_equals($mine, $bind);
    }
}
