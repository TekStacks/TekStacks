<?php

namespace App\Demo;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * A demo company demo:seed has just built, as a package's demo seeder sees it (App\Demo\DemoSeeder).
 */
final class DemoCompany
{
    /**
     * @param  string  $slug  summit or fscu (App\Console\Commands\DemoSeed::COMPANIES)
     * @param  array<string, User>  $users  the team, by the first name the seeder knows them by (renee, sam, naomi...)
     * @param  Carbon  $now  the real present; the clock is moved while seeding
     * @param  Command  $command  demo:seed, for its options and its output
     */
    public function __construct(
        public readonly string $slug,
        public readonly Tenant $tenant,
        public readonly User $admin,
        public readonly array $users,
        public readonly Carbon $now,
        public readonly Command $command,
    ) {}

    /**
     * Runs the callback as the company, in its main organization, acting as its admin at the present time, then
     * restores the clock, the signed in user and the tenant.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        $clock = Carbon::getTestNow();
        $guard = auth()->guard('web');
        $user = $guard->user();
        Carbon::setTestNow($this->now);
        $guard->setUser($this->admin);

        try {
            return app(Tenancy::class)->run($this->tenant, function () use ($callback) {
                app(Tenancy::class)->useOrganization($this->tenant->defaultOrganization());

                return $callback();
            });
        } finally {
            Carbon::setTestNow($clock);
            $user ? $guard->setUser($user) : $guard->forgetUser();
        }
    }

    /** $daysAgo days before now, at a working hour in the company's time zone, as demo:seed moves the clock. */
    public function daysAgo(int $daysAgo): Carbon
    {
        $at = $this->now->copy()->setTimezone('America/Chicago')->subDays($daysAgo)->setTime(8 + $daysAgo % 9, ($daysAgo * 13) % 60)->utc();

        return $at->min($this->now);
    }

    /** A version 4 UUID from demo:seed's seeded generator, so ids repeat between runs. */
    public function uuid(): string
    {
        $hex = '';
        for ($i = 0; $i < 32; $i++) {
            $hex .= '0123456789abcdef'[mt_rand(0, 15)];
        }

        return sprintf('%s-%s-4%s-%s%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), '89ab'[mt_rand(0, 3)], substr($hex, 17, 3), substr($hex, 20, 12));
    }
}
