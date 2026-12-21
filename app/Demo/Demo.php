<?php

namespace App\Demo;

use App\Console\Commands\DemoSeed;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The public demo instance (config/demo.php). Visitors sign in to the demo companies without a password, change
 * anything they like, and demo:reset seeds the companies again every few hours.
 */
class Demo
{
    private const RESETTING_KEY = 'demo:resetting';

    /** Every demo user's password, listed on the landing page (demo:seed sets it). */
    public const PASSWORD = 'password';

    public static function active(): bool
    {
        return (bool) config('demo.enabled');
    }

    /** slug => [company name, the email of the user visitors are signed in as] */
    public static function companies(): array
    {
        return DemoSeed::COMPANIES;
    }

    public static function isDemoCompany(?Tenant $tenant): bool
    {
        return $tenant !== null && isset(self::companies()[$tenant->slug]);
    }

    /** The user visitors are signed in as: on the demo, nobody may change their role, email, sign in or status. */
    public static function protects(User $user): bool
    {
        if (! self::active()) {
            return false;
        }

        $tenant = $user->tenant;

        // The stored email, so a change on its way in cannot be what unprotects the user.
        return self::isDemoCompany($tenant) && strcasecmp((string) ($user->getOriginal('email') ?? $user->email), self::companies()[$tenant->slug][1]) === 0;
    }

    /** The user a visitor to this demo company is signed in as. */
    public static function userFor(Tenant $tenant): ?User
    {
        return self::isDemoCompany($tenant)
            ? User::where('tenant_id', $tenant->getKey())->where('email', self::companies()[$tenant->slug][1])->first()
            : null;
    }

    /** The next reset, on the hour, every reset_every_hours hours from midnight UTC. */
    public static function nextReset(?Carbon $now = null): Carbon
    {
        $now = ($now ?? Carbon::now())->copy()->utc();
        $every = max(1, (int) config('demo.reset_every_hours'));
        $hour = (intdiv($now->hour, $every) + 1) * $every;

        return $now->copy()->startOfDay()->addHours($hour);
    }

    /** The cron expression for the reset schedule. */
    public static function cron(): string
    {
        return '0 */'.max(1, (int) config('demo.reset_every_hours')).' * * *';
    }

    public static function startResetting(): void
    {
        Cache::put(self::RESETTING_KEY, true, now()->addMinutes(15));
    }

    public static function finishResetting(): void
    {
        Cache::forget(self::RESETTING_KEY);
    }

    public static function isResetting(): bool
    {
        return (bool) Cache::get(self::RESETTING_KEY, false);
    }
}
