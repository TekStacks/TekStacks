<?php

namespace App\Http\Resources;

use App\Imports\RecordTypes;
use App\Imports\Sources;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;

/**
 * An incoming update, for /v1/incoming-updates: a new record, the changed fields of one, or (kind `status`) an employee
 * or service a full sync no longer sends, to mark as left or to cancel, that a source proposed. `values` holds each
 * field's old and new value, a hidden field's as Hidden. `record` is the record it changes, or the one applying it
 * wrote, as a stub; null for a new one still waiting. `batch` is the id of the import or sync it came in. `client` is
 * null for one with none; `needs_client` says it waits for its connection's client to be picked before it can be applied.
 * `resolved_by` names the person or the company API token that applied or rejected it, null when its source applied it.
 *
 * @property IncomingUpdate $resource
 */
class IncomingUpdateResource extends PublicResource
{
    public const OBJECT = 'incoming_update';

    public const WITH = ['resolvedBy', 'resolvedByToken'];

    /**
     * The record each update names, and its batch, read here so rendering never queries. A batch that came with
     * no client has none, so it is read whichever client is in view.
     */
    protected static function prepare(EloquentCollection $models): void
    {
        $batches = ImportBatch::withoutGlobalScope(OrganizationScope::class)->whereIn('id', $models->pluck('import_batch_id')->unique())->get()->keyBy('id');
        $models->each(fn (IncomingUpdate $update) => $update->setRelation('record', $update->record())->setRelation('batch', $batches[$update->import_batch_id] ?? null));
    }

    protected function fields(Request $request): array
    {
        $update = $this->resource;
        $record = $this->related('record');

        return [
            'source' => $update->source,
            'source_name' => app(Sources::class)->get($update->source)->name,
            'record_type' => $update->record_type,
            'kind' => $update->kind,
            'state' => $update->state,
            'reason' => $update->reason,
            'values' => RecordTypes::masked($update->record_type, $update->values),
            'record' => $record === null || $record->getAttribute('public_id') === null ? null : self::stubFor($record),
            'batch' => $this->related('batch')?->getAttribute('public_id'),
            'needs_client' => $update->needsClient(),
            'resolved_by' => $this->person('resolvedBy') ?? $this->related('resolvedByToken')?->label(),
            'resolved_at' => $this->time($update->resolved_at),
        ];
    }
}
