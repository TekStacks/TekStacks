<?php

namespace App\Imports;

use App\Features\Feature;
use App\Jobs\SyncSourceConnection;
use App\Models\SourceConnection;
use App\Tenancy\TenantScope;
use Throwable;

/**
 * Queues a sync of every connection, in every company, that is due for one: one never synced, or whose last sync
 * started, succeeded or not, about as long ago as its source's adapter waits between syncs. A connection whose
 * source has no adapter, that has no client yet, with a sync already queued or running, or in a company without the plan's outside sources or
 * the feature its source's records need, is left. One that fails is reported and the rest go on.
 */
final class SyncDueConnections
{
    /**
     * How long before its interval is up a connection counts as due, so a sync that started a little after the hourly
     * run is not pushed back an hour.
     */
    private const EARLY_MINUTES = 15;

    public function __construct(private readonly Sources $sources) {}

    /** @return int how many syncs it queued */
    public function __invoke(): int
    {
        $queued = 0;
        $adapted = $this->adapted();
        $connections = SourceConnection::withoutGlobalScope(TenantScope::class)->with('tenant')->whereIn('source', array_keys($adapted))->get();
        foreach ($connections as $connection) {
            try {
                if (! $connection->tenant->hasFeature(Feature::OutsideSources) || ! $adapted[$connection->source]->onPlan($connection->tenant) || $connection->needsClient() || ! $this->due($connection, $adapted[$connection->source]->adapter) || ! $this->claim($connection)) {
                    continue;
                }
                SyncSourceConnection::dispatch($connection->getKey());
                $queued++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $queued;
    }

    /** @return array<string, Source> the sources that fetch from their provider, by key */
    private function adapted(): array
    {
        return array_filter($this->sources->all(), fn (Source $source) => $source->adapter !== null);
    }

    private function due(SourceConnection $connection, Adapter $adapter): bool
    {
        $last = $connection->last_attempted_at ?? $connection->last_synced_at;

        return $last === null || $last->lte(now()->subHours($adapter->syncInterval())->addMinutes(self::EARLY_MINUTES));
    }

    /** Marks the connection as syncing in one statement, unless a sync of it is already queued or running. */
    private function claim(SourceConnection $connection): bool
    {
        return SourceConnection::withoutGlobalScope(TenantScope::class)->whereKey($connection->getKey())
            ->where(fn ($query) => $query->whereNull('sync_started_at')->orWhere('sync_started_at', '<=', now()->subMinutes(SourceConnection::SYNC_TIMEOUT_MINUTES)))
            ->update(['sync_started_at' => now()]) === 1;
    }
}
