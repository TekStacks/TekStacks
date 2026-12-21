<?php

namespace App\Auth;

use App\Auth\SignIn\SignInMethod;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Carries a sign in from one host to another. Sessions never cross hosts, so
 * sign up on app. hands the user to their tenant's host with a ticket that works once, within a minute, for that user
 * only.
 *
 * @api
 */
class LoginTicket
{
    private const TTL_SECONDS = 60;

    /**
     * A ticket that signs $user in on their company's host once, recorded as $method. With $bind, only the browser that
     * started the sign in can use it (LoginBinding).
     */
    public function issue(User $user, ?SignInMethod $method = null, ?string $bind = null): string
    {
        $method ??= SignInMethod::signup();
        $ticket = Str::random(64);

        Cache::put(self::key($ticket), ['user' => $user->getKey(), 'method' => $method->value, 'bind' => $bind], self::TTL_SECONDS);

        return $ticket;
    }

    /**
     * The user id the ticket was issued for, once. Null if it is unknown,
     * expired or already used.
     */
    public function redeem(string $ticket): ?int
    {
        return $this->redeemWithMethod($ticket)['user'] ?? null;
    }

    /** @return array{user: int, method: SignInMethod, bind: ?string}|null */
    public function redeemWithMethod(string $ticket): ?array
    {
        $stored = strlen($ticket) === 64 ? Cache::pull(self::key($ticket)) : null;

        // A provider's ticket finds nothing once its package is gone.
        $method = is_array($stored) ? SignInMethod::tryFrom((string) $stored['method']) : null;

        return $method !== null ? ['user' => (int) $stored['user'], 'method' => $method, 'bind' => $stored['bind'] ?? null] : null;
    }

    private static function key(string $ticket): string
    {
        return 'login:ticket:'.hash('sha256', $ticket);
    }
}
