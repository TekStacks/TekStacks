<?php

namespace App\Console\Commands;

use App\Imports\Sources;
use App\Mail\MailSwitch;
use App\Models\IncomingUpdate;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\Imports\IncomingUpdatesWaiting;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Console\Command;

/**
 * The daily digest of waiting incoming updates (pending or failed): in each company with some, every active person with
 * incoming.review who has not turned it off gets one email counting them by source, across every client.
 */
class DigestIncomingUpdates extends Command
{
    protected $signature = 'incoming:digest';

    protected $description = 'Email the people who review incoming updates how many incoming updates are waiting';

    public function getDescription(): string
    {
        return MailSwitch::off() ? 'Tell the people who review incoming updates how many incoming updates are waiting, in their Inbox' : parent::getDescription();
    }

    public function handle(Tenancy $tenancy, Sources $sources): int
    {
        $sent = 0;
        $tenants = Tenant::query()->whereIn('id', IncomingUpdate::withoutGlobalScopes([TenantScope::class, OrganizationScope::class])
            ->whereIn('state', IncomingUpdate::OPEN)->select('tenant_id'))->get();

        foreach ($tenants as $tenant) {
            $tenancy->run($tenant, function () use ($tenant, $tenancy, $sources, &$sent) {
                $tenancy->useAllOrganizations();
                $counts = IncomingUpdate::query()->whereIn('state', IncomingUpdate::OPEN)
                    ->selectRaw('source, count(*) as waiting')->groupBy('source')->orderBy('source')->pluck('waiting', 'source')
                    ->mapWithKeys(fn ($count, string $source) => [$sources->get($source)->name => (int) $count])->all();

                User::query()->where('incoming_digest', true)->get()->filter(fn (User $user) => $user->isActive() && $user->can('incoming.review'))
                    ->each(function (User $user) use ($counts, $tenant, &$sent) {
                        $user->notify(new IncomingUpdatesWaiting($counts, $tenant));
                        $sent++;
                    });
            });
        }
        $this->info("Sent {$sent} digests.");

        return self::SUCCESS;
    }
}
