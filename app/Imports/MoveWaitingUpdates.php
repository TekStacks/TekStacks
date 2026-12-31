<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Audit\AuditContext;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Models\Organization;
use App\Models\RejectedValue;
use App\Models\SourceConnection;
use App\Models\SourceLink;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;

/**
 * Moves the updates a connection left waiting without a client to the client picked for it, each logged as moved, and
 * applies none. One for a record the client already has becomes a change to that record, logged as matched, or, when
 * nothing differs, links the record to the source and is withdrawn. The connection's batches go along, except one with
 * updates in another client, and so does what was rejected without a client, so it is not proposed again.
 *
 * @internal
 */
final class MoveWaitingUpdates
{
    public function __construct(private readonly Intake $intake, private readonly Tenancy $tenancy) {}

    public function __invoke(SourceConnection $connection, Organization $client): void
    {
        $updates = $connection->pendingUpdates()->whereNull('organization_id')->orderBy('id')->lockForUpdate()->get();
        $connection->pendingUpdates()->whereKey($updates->modelKeys())->update(['organization_id' => $client->getKey()]);
        $updates->each(fn (IncomingUpdate $update) => $update->setAttribute('organization_id', $client->getKey())->syncOriginal());

        $this->tenancy->inOrganization($client, function () use ($connection, $client, $updates) {
            $kept = $updates->diff($this->match($connection, $updates));
            Audit::recordMany('incoming_update', 'moved', $kept, ['source' => $connection->source, 'connection' => $connection->name, 'client' => $client->name]);
            $this->moveRejections($connection, $client);
        });
        $this->moveBatches($connection, $client);
    }

    /**
     * Matches each update for a new record to the records of the client in view: first the ones holding exactly what an
     * update names, then the looser matches among what is left.
     *
     * @param  Collection<int, IncomingUpdate>  $updates
     * @return Collection<int, IncomingUpdate> the updates withdrawn because their record already holds every value
     */
    private function match(SourceConnection $connection, Collection $updates): Collection
    {
        $withdrawn = new Collection;
        $later = [];
        // The source's id each record was matched under, by record type and key.
        $taken = [];
        foreach ([false, true] as $last) {
            foreach ($last ? $later : $updates->where('kind', 'new') as $update) {
                $loose = false;
                $others = array_filter($taken[$update->record_type] ?? [], fn (?string $sourceId) => $sourceId !== $update->source_record_id);
                $match = $this->intake->matched($connection, $update, $others, $loose);
                if ($loose && ! $last) {
                    $later[] = $update;
                } elseif ($match !== null) {
                    [$record, $diff] = $match;
                    $taken[$update->record_type][$record->getKey()] = $update->source_record_id;
                    if ($diff === []) {
                        Audit::as(app(AuditContext::class)->actorType() ?? 'user', fn () => SourceLink::linkRecord($update->source, $update->record_type, $update->source_record_id, $record, $connection->getKey()),
                            app(Sources::class)->get($update->source)->name);
                        activity()->withoutLogs(fn () => $update->delete());
                        $withdrawn->push($update);
                    } else {
                        activity()->withoutLogs(fn () => $update->forceFill(['kind' => 'changed', 'record_id' => $record->getKey(), 'values' => $diff])->save());
                    }
                    Audit::record('incoming_update', $diff === [] ? 'withdrawn' : 'matched', $update, ['source' => $update->source, 'record_type' => $update->record_type,
                        'values' => RecordTypes::masked($update->record_type, $diff)]);
                }
            }
        }

        return $withdrawn;
    }

    private function moveBatches(SourceConnection $connection, Organization $client): void
    {
        $batches = ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('source_connection_id', $connection->getKey())->whereNull('organization_id')
            ->whereDoesntHave('updates', fn ($query) => $query->withoutGlobalScope(OrganizationScope::class)->where('organization_id', '!=', $client->getKey()))->get();
        foreach ($batches as $batch) {
            $batch->forceFill(['organization_id' => $client->getKey()])->save();
        }
    }

    /** Moves what was rejected on the connection's updates while they had no client to the client in view. */
    private function moveRejections(SourceConnection $connection, Organization $client): void
    {
        $rejected = IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereNull('organization_id')->where('state', IncomingUpdate::REJECTED)
            ->whereIn('import_batch_id', ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('source_connection_id', $connection->getKey())->select('id'))->get();
        foreach ($rejected as $update) {
            $sourceId = $update->record_id === null ? $update->source_record_id : null;
            $memory = RejectedValue::of($update->source, $update->record_type, $update->record_id, $sourceId, withoutClient: true);
            if ($memory !== null && RejectedValue::of($update->source, $update->record_type, $update->record_id, $sourceId) === null) {
                $memory->forceFill(['organization_id' => $client->getKey()])->save();
            }
        }
    }
}
