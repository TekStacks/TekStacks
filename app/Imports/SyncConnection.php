<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Models\SourceConnection;
use App\Models\User;
use App\Notifications\Imports\SourceSyncFailing;
use App\Support\OutboundFailure;
use App\Tenancy\Tenancy;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Syncs a connection in the company in view: fetches every record type its source's adapter yields and hands each to
 * the intake as the source (as everything the provider holds, unless the adapter only updates), then records when it
 * synced, logged on the connection with what each record type proposed, and clears the count of failures. A sync that
 * fails keeps the reason on the connection, logged as failed, and the third in a row tells the people who manage
 * sources. A provider that says try later is not counted, and the TryLater is thrown on. Two syncs of one connection
 * never run at once: one that finds another running does nothing. A connection whose source has no adapter, or
 * that has no client yet, is left as it is. However the sync ends, the connection no longer reads as syncing.
 */
final class SyncConnection
{
    /** How much of a failed sync's reason is kept. */
    private const ERROR_LENGTH = 500;

    /** How many syncs in a row fail before the people who manage sources are told. */
    public const FAILURES_TO_NOTIFY = 3;

    public function __construct(private readonly Sources $sources, private readonly Intake $intake) {}

    /** @throws TryLater when the provider asks to slow down */
    public function __invoke(SourceConnection $connection): void
    {
        $source = $this->sources->all()[$connection->source] ?? null;
        $adapter = $source?->adapter;
        if ($adapter === null || $connection->needsClient()) {
            return;
        }
        $lock = self::lock($connection);
        if (! $lock->get()) {
            return;
        }

        try {
            $connection->forceFill(['sync_started_at' => now(), 'last_attempted_at' => now()])->save();
            Audit::as('source', function () use ($source, $adapter, $connection) {
                $counts = [];
                $updatesOnly = $adapter->updatesOnly();
                foreach ($adapter->recordTypes() as $recordType) {
                    $rows = $adapter->fetch($connection->credentials, $recordType);
                    $counts[$recordType] = ($this->intake)(null, $source->key, $recordType, $rows, connection: $connection, full: ! $updatesOnly, updatesOnly: $updatesOnly)->counts;
                }
                $connection->forceFill(['last_synced_at' => now(), 'last_error' => null, 'sync_failures' => 0, 'failure_notice_sent' => false])->save();
                Audit::record('source_connection', 'synced', $connection, ['source' => $source->key, 'counts' => $counts]);
            }, $source->name);
        } catch (TryLater $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->failed($connection, $source, $e);
        } finally {
            $connection->forceFill(['sync_started_at' => null])->save();
            $lock->release();
        }
    }

    /**
     * Keeps why the sync failed on the connection and writes it to the app's log, with every typed credential and
     * address query hidden, counts the failure and logs it on the connection without the reason. When the count reaches
     * FAILURES_TO_NOTIFY, every active person in the company who manages sources is told, once until a sync succeeds.
     */
    private function failed(SourceConnection $connection, Source $source, Throwable $e): void
    {
        $secrets = $source->hidden($connection->credentials);
        OutboundFailure::log('A source connection failed to sync', $e, ['connection' => $connection->public_id, 'source' => $source->key], $secrets);
        $reason = str_replace($secrets, '[hidden]', OutboundFailure::redact($e->getMessage()));
        $connection->forceFill(['last_error' => Str::limit($reason, self::ERROR_LENGTH), 'sync_failures' => $connection->sync_failures + 1])->save();
        Audit::as('source', fn () => Audit::record('source_connection', 'sync_failed', $connection, ['source' => $source->key]), $source->name);
        if ($connection->sync_failures < self::FAILURES_TO_NOTIFY || $connection->failure_notice_sent) {
            return;
        }

        $tenant = app(Tenancy::class)->tenant();
        $notice = new SourceSyncFailing($connection->name, $source->name, $connection->sync_failures, $connection->last_error, $tenant);
        User::query()->get()->filter(fn (User $user) => $user->isActive() && $user->can('sources.manage'))->each(function (User $user) use ($notice) {
            // A refused mail is reported, so the others are still told.
            try {
                $user->notify($notice);
            } catch (Throwable $e) {
                report($e);
            }
        });
        $connection->forceFill(['failure_notice_sent' => true])->save();
    }

    /** Ends a sync of the connection that was stopped before it could finish, so the next one can run. */
    public function stopped(SourceConnection $connection): void
    {
        $connection->forceFill(['sync_started_at' => null])->save();
        self::lock($connection)->forceRelease();
    }

    /** The lock a sync of the connection holds while it runs. */
    public static function lock(SourceConnection $connection): Lock
    {
        return Cache::lock("source-connection-sync:{$connection->getKey()}", SourceConnection::SYNC_TIMEOUT_MINUTES * 60);
    }
}
