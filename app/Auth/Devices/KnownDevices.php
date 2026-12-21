<?php

namespace App\Auth\Devices;

use App\Models\KnownDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Browsers that have signed in to an account. A per account cookie holds a random token and
 * an HMAC tying it to the account; only the token's hash is stored. One browser shared by several
 * accounts keeps a separate device for each.
 */
final class KnownDevices
{
    public const COOKIE_MINUTES = 525600;

    public static function cookieName(User $user): string
    {
        return 'tsd_'.substr(hash_hmac('sha256', 'device|'.$user->public_id, (string) config('app.key')), 0, 16);
    }

    private static function signature(User $user, string $token): string
    {
        return hash_hmac('sha256', $user->public_id.'|'.$token, (string) config('app.key'));
    }

    public static function current(User $user, ?Request $request = null): ?KnownDevice
    {
        $request ??= request();
        $value = (string) $request->cookie(self::cookieName($user));
        [$token, $signature] = array_pad(explode('.', $value, 2), 2, '');
        if ($token === '' || ! hash_equals(self::signature($user, $token), $signature)) {
            return null;
        }

        return KnownDevice::where('user_id', $user->getKey())->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
    }

    /**
     * Updates a recognized device, or records a new one and queues its cookie.
     *
     * @return array{0: KnownDevice, 1: bool} the device and whether it is new
     */
    public static function remember(User $user, ?Request $request = null): array
    {
        $request ??= request();
        if ($device = self::current($user, $request)) {
            $device->forceFill(['last_ip' => $request->ip(), 'last_seen_at' => now()])->saveQuietly();

            return [$device, false];
        }

        $token = Str::random(48);
        $device = KnownDevice::create([
            'user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token), 'label' => self::label($request->userAgent()),
            'first_ip' => $request->ip(), 'last_ip' => $request->ip(), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        Cookie::queue(Cookie::make(self::cookieName($user), $token.'.'.self::signature($user, $token), self::COOKIE_MINUTES, '/',
            config('session.domain'), config('session.secure') ?? $request->isSecure(), true, false, 'lax'));

        return [$device, true];
    }

    /** "Chrome on Windows", from the user agent; good enough to recognize, never trusted. */
    public static function label(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $platform = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $platform ? "{$browser} on {$platform}" : $browser;
    }
}
