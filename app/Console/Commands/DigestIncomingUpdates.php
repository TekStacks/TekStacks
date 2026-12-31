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
use Illuminate\Support\Collection;

/**
 * The daily digest of waiting incoming updates (pending or failed): in each company with some, every active person with
 * incoming.review who has not turned it off gets one email counting them by source, across every client, and by client
 * in a company that manages clients.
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
                $waiting = IncomingUpdate::query()->whereIn('state', IncomingUpdate::OPEN)->with('organization')
                    ->selectRaw('organization_id, source, count(*) as waiting')->groupBy('organization_id', 'source')->orderBy('source')->get();
                $bySource = fn (Collection $updates) => $updates->groupBy(fn (IncomingUpdate $update) => $sources->get($update->source)->name)
                    ->map(fn (Collection $of) => (int) $of->sum('waiting'))->all();
                $counts = $bySource($waiting);
                $clients = ! $tenant->managesClients() ? [] : $waiting->groupBy('organization_id')
                    ->map(fn (Collection $of) => ['client' => $of->first()->organization?->name, 'counts' => $bySource($of)])
                    ->sortBy(fn (array $client) => [$client['client'] === null, mb_strtolower((string) $client['client'])])->values()->all();

                User::query()->where('incoming_digest', true)->get()->filter(fn (User $user) => $user->isActive() && $user->can('incoming.review'))
                    ->each(function (User $user) use ($counts, $clients, $tenant, &$sent) {
                        $user->notify(new IncomingUpdatesWaiting($counts, $tenant, $clients));
                        $sent++;
                    });
            });
        }
        $this->info("Sent {$sent} digests.");

        return self::SUCCESS;
    }
}
