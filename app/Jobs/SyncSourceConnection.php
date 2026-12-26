<?php

namespace App\Jobs;

use App\Imports\SyncConnection;
use App\Imports\TryLater;
use App\Models\SourceConnection;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Syncs a connection queued for it, in its company. One deleted since it was queued is skipped. A provider that says
 * try later is synced again after the wait it asked for, a few times at most, the connection reading as syncing until
 * then; after that it waits for its next sync. It carries the connection's key only, never its credentials.
 */
class SyncSourceConnection implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    /** How many times a sync is queued again for a provider that says try later. */
    public const TRY_LATER_RETRIES = 3;

    /** The longest wait a provider's try later is given, so the connection still reads as syncing when it runs. */
    private const LONGEST_WAIT_SECONDS = 1800;

    /** @param  int  $retries  how many times it was queued again for a try later */
    public function __construct(public readonly int $connectionId, public readonly int $retries = 0) {}

    public function handle(SyncConnection $sync, Tenancy $tenancy): void
    {
        $connection = self::connection($this->connectionId);
        if ($connection === null) {
            return;
        }

        try {
            $tenancy->run($connection->tenant, fn () => $sync($connection));
        } catch (TryLater $e) {
            if ($this->retries < self::TRY_LATER_RETRIES) {
                $connection->forceFill(['sync_started_at' => now()])->save();
                self::dispatch($this->connectionId, $this->retries + 1)->delay(min(max($e->seconds, 1), self::LONGEST_WAIT_SECONDS));
            }
        }
    }

    /** Ends the sync when the worker stops it, for a timeout, so the next Sync now runs. */
    public function failed(?Throwable $e): void
    {
        $connection = self::connection($this->connectionId);
        if ($connection !== null) {
            app(SyncConnection::class)->stopped($connection);
        }
    }

    private static function connection(int $id): ?SourceConnection
    {
        return SourceConnection::withoutGlobalScope(TenantScope::class)->with('tenant')->find($id);
    }
}
