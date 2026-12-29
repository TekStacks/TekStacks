<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Audit\AuditContext;
use App\Auth\Actor;
use App\Models\ApiToken;
use App\Models\FieldOrigin;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Models\Organization;
use App\Models\RejectedValue;
use App\Models\SourceConnection;
use App\Models\SourceLink;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies or rejects one incoming update. Applying writes the record through its record type's write class as the
 * person or company API token applying it, custom field values (`custom.{key}`, a checkbox as yes or no) among the
 * rest, and links the record to the source by the source's own id for it, through the connection it came through,
 * keeping each field's origin (the source and when). Each entry those writes log names the source it came through. A
 * refusal from the write class leaves the update pending (or failed) with the reason, is logged on it and is thrown on.
 * Both need incoming.review and the permission to see the record type, act only on a pending or failed update and are
 * logged on it. Many can be applied or rejected at once: a refusal then marks that update failed with its reason, and
 * the rest still go through. The record is written in the update's client; one with no client is applied only once
 * whoever applies it picks one of the company's clients, which it then keeps, and the pick is logged with it, while one
 * with no client whose record no client owns is applied as it is. When the picked client already has the record, by the
 * type's keys, nothing new is written: the record is linked, and the update becomes a change to it to review. An update
 * from a connection with auto-apply on can instead be applied with no person or token, logged as the source acting,
 * except one that ends a record its source no longer sends. A secret field is decrypted only for the write class, and
 * its entries read it as Hidden. A status that handing equipment over replaced is kept among the update's values when
 * the row names none, so an undo puts it back. An update from an undo puts old values back without recording them as
 * the source's, or deletes a record the batch created through its write class, with the record's source links and field
 * origins, unless it was edited or used since the undo was proposed. Applying one needs imports.run in place of the
 * write class's own permission; rejecting one remembers nothing.
 *
 * @api
 */
final class ApplyIncomingUpdate
{
    /**
     * @param  ?Organization  $client  the client picked for an update that has none
     * @return Model the record written, or the one the picked client already has
     *
     * @throws AuthorizationException without incoming.review or the permission to see the record type, without
     *                                imports.run for an update from an undo, or when the write class refuses the actor
     * @throws ValidationException when the write class refuses the values, or the update has no client and none of
     *                             the company's is picked, or a client other than its own, or one for a record no
     *                             client owns, is picked for it
     * @throws Conflict when the update is no longer pending or failed
     */
    public function apply(Actor $actor, IncomingUpdate $update, ?Organization $client = null): Model
    {
        self::authorize($actor, $update);
        if ($client !== null && (int) $client->tenant_id !== (int) $update->tenant_id) {
            throw ValidationException::withMessages(['client' => 'Choose one of your clients.']);
        }
        if ($client !== null && $update->organization_id === null && ! $update->needsClient()) {
            throw ValidationException::withMessages(['client' => 'This record belongs to no client.']);
        }
        if ($client !== null && $update->organization_id !== null && (int) $update->organization_id !== (int) $client->getKey()) {
            throw ValidationException::withMessages(['client' => "This update is already for {$update->organization?->name}."]);
        }

        return $this->write($actor, $update, $client);
    }

    /**
     * Applies each update, the list values they propose before the records that wait for them. One the write class
     * refuses is marked failed with its reason and when it failed, and logged as failed, and the rest still apply. One already applied or
     * rejected, waiting for its client to be picked, of a record type the person may not see, or with a client while all
     * clients are in view, is skipped and left as it is.
     *
     * @param  iterable<IncomingUpdate>  $updates
     * @return array{applied: int, failed: int, skipped: int}
     *
     * @throws AuthorizationException without incoming.review
     */
    public function applyMany(User $user, iterable $updates): array
    {
        Authorize::to($user, 'incoming.review');
        $updates = collect($updates);
        $batchTypes = ImportBatch::withoutGlobalScope(OrganizationScope::class)->whereIn('id', $updates->pluck('import_batch_id')->unique())->pluck('record_type', 'id');
        $result = ['applied' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($updates->sortBy(fn (IncomingUpdate $update) => self::order($update, $batchTypes[$update->import_batch_id] ?? null)) as $update) {
            if (! self::inView($user, $update) || $update->needsClient()) {
                $result['skipped']++;

                continue;
            }
            try {
                $this->write($user, $update, failOnRefusal: true);
                $result['applied']++;
            } catch (ValidationException|AuthorizationException|Conflict) {
                $state = IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereKey($update->getKey())->value('state');
                $result[$state === IncomingUpdate::FAILED ? 'failed' : 'skipped']++;
            }
        }

        return $result;
    }

    /**
     * Where an update goes in a bulk apply: the list values a batch proposes before the records that wait for them; in an
     * undo, the old values put back first, then the records deleted before the list values they use.
     */
    private static function order(IncomingUpdate $update, ?string $batchType): int
    {
        return match ($update->kind) {
            'undo' => 0,
            'delete' => $update->record_type === $batchType ? 1 : 2,
            default => $update->record_type === $batchType ? 1 : 0,
        };
    }

    /**
     * Rejects each update, as reject() does. One already applied or rejected, of a record type the person may not see,
     * or with a client while all clients are in view, is skipped and left as it is.
     *
     * @param  iterable<IncomingUpdate>  $updates
     * @return array{rejected: int, skipped: int}
     *
     * @throws AuthorizationException without incoming.review
     */
    public function rejectMany(User $user, iterable $updates): array
    {
        Authorize::to($user, 'incoming.review');
        $result = ['rejected' => 0, 'skipped' => 0];
        foreach ($updates as $update) {
            if (! self::inView($user, $update)) {
                $result['skipped']++;

                continue;
            }
            try {
                $this->reject($user, $update);
                $result['rejected']++;
            } catch (AuthorizationException|Conflict) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /**
     * Whether the person may see the update's record type, and it is reviewed in the view: across all clients only one
     * with no client is.
     */
    private static function inView(User $user, IncomingUpdate $update): bool
    {
        return RecordTypes::viewable($user, $update->record_type)
            && (! app(Tenancy::class)->viewingAllOrganizations() || $update->organization_id === null);
    }

    /**
     * Applies the update as its source, with no person behind it, while the connection it came through has auto-apply
     * on. Every entry it writes, a refusal among them, names the `source` actor and the source.
     *
     * @return Model the record written
     *
     * @throws AuthorizationException when the update came through no connection, or its connection has auto-apply off,
     *                                when it ends a record its source no longer sends, or when the write class refuses
     * @throws ValidationException when the write class refuses the values, or the update has no client
     * @throws Conflict when the update is no longer pending or failed
     */
    public function autoApply(IncomingUpdate $update): Model
    {
        $connection = self::connectionOf($update);
        if ($connection === null || ! (bool) SourceConnection::query()->whereKey($connection)->value('auto_apply')) {
            throw new AuthorizationException('Auto-apply is not on for the connection this update came through.');
        }
        if ($update->kind === IncomingUpdate::STATUS) {
            throw new AuthorizationException($update->record_type === 'employees' ? 'Marking someone as left is never applied automatically.'
                : 'Ending a record its source no longer sends is never applied automatically.');
        }

        return Audit::as('source', fn () => $this->write(null, $update), app(Sources::class)->get($update->source)->name);
    }

    /**
     * Applies an update that completing a spreadsheet import made, as the person completing it, who needs imports.run
     * and the permission to see the record type in place of incoming.review.
     *
     * @return Model the record written
     *
     * @throws AuthorizationException without imports.run or the permission to see the record type, or when the write
     *                                class refuses the person
     * @throws ValidationException when the write class refuses the values
     * @throws Conflict when the update is no longer pending, or its record is gone
     *
     * @internal
     */
    public function applyImported(User $user, IncomingUpdate $update): Model
    {
        Authorize::to($user, 'imports.run');
        if (! RecordTypes::viewable($user, $update->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }

        return $this->write($user, $update);
    }

    /**
     * Writes the update to its record in its client, or the client picked for it, as the person or company API token,
     * or as the source when there is neither, and marks it applied. A refusal keeps its state, or marks it failed when asked.
     */
    private function write(?Actor $actor, IncomingUpdate $update, ?Organization $client = null, bool $failOnRefusal = false): Model
    {
        $source = app(Sources::class)->get($update->source);
        $picked = $update->organization_id === null ? $client : null;
        // A record no client owns, waiting with no client, is written as the client in view writes one.
        $organization = $client ?? $update->organization ?? ($update->needsClient()
            ? throw ValidationException::withMessages(['client' => 'Pick a client before applying this update.']) : app(Tenancy::class)->organization());

        try {
            return app(Tenancy::class)->inOrganization($organization, fn () => DB::transaction(function () use ($actor, $update, $source, $picked) {
                $this->lockPending($update);
                if ($picked !== null) {
                    activity()->withoutLogs(fn () => $update->forceFill(['organization_id' => $picked->getKey()])->save());
                    if ($update->record_id === null && ($matched = $this->matchedIn($actor, $update, $picked, $source)) !== null) {
                        return $matched;
                    }
                }
                $writer = (new RecordWriters($actor, new ImportLinks, new ImportReport))->withOwnFieldKeys()->for($update->record_type);
                if ($update->kind === 'delete') {
                    return Authorize::asUndo($actor, fn () => $this->delete($actor, $update, $writer, $source, $picked));
                }
                $values = RecordTypes::open($update->record_type, array_map(fn (array $field) => $field['new'], $update->values));
                $checkboxes = RecordTypes::checkboxes($update->record_type);
                $custom = [];
                foreach ($values as $field => $value) {
                    if (str_starts_with($field, 'custom.')) {
                        $custom[substr($field, 7)] = in_array($field, $checkboxes, true) ? $value === '1' : $value;
                        unset($values[$field]);
                    }
                }
                $row = $values;
                $record = $update->record();
                if ($update->record_id !== null && $record === null) {
                    throw new Conflict('The record this update changes is gone.');
                }
                $type = RecordTypes::get($update->record_type);
                if (isset($type['values'])) {
                    $values = $type['values']::toWrite($values, $record, $update->kind === 'undo'
                        ? RecordTypes::open($update->record_type, array_map(fn (array $field) => $field['applied'] ?? null, $update->values)) : []);
                }
                if ($record === null) {
                    $values = [...$type['defaults'] ?? [], ...$values];
                }

                $actorType = app(AuditContext::class)->actorType() ?? 'user';
                $replaced = [];
                $writes = function () use ($actorType, $actor, $writer, $type, $record, $values, $custom, $row, $update, $source, &$replaced) {
                    return Audit::as($actorType, function () use ($actor, $writer, $type, $record, $values, $custom, $row, $update, &$replaced) {
                        if ($record === null) {
                            $record = $writer['write']($values + ($custom === [] ? [] : ['custom' => json_encode($custom)]), '');
                        } else {
                            ($writer['change'] ?? $writer['update'])($record, $values + ($custom === [] ? [] : ['custom' => $custom]));
                        }
                        if (isset($type['values']) && method_exists($type['values'], 'handOver')) {
                            $replaced = $type['values']::handOver($actor, $record, $row);
                        }
                        if ($update->source_record_id !== null) {
                            SourceLink::linkRecord($update->source, $update->record_type, $update->source_record_id, $record, self::connectionOf($update));
                        }
                        if ($update->kind !== 'undo') {
                            FieldOrigin::written($update, $record);
                        }

                        return $record;
                    }, $source->name);
                };
                $record = $update->kind === 'undo' ? Authorize::asUndo($actor, $writes) : $writes();

                // What the hand over replaced is kept with the update, so undoing it puts it back.
                $recorded = $update->record_id !== null && $update->kind !== 'undo' ? $replaced : [];
                activity()->withoutLogs(fn () => $update->forceFill(['state' => IncomingUpdate::APPLIED, 'record_id' => $record->getKey(), 'reason' => null,
                    'values' => [...$update->values, ...$recorded], ...self::resolvedBy($actor), 'resolved_at' => now()])->save());
                Audit::record('incoming_update', 'applied', $update, ['source' => $update->source, 'record_type' => $update->record_type, 'values' => RecordTypes::masked($update->record_type, $update->values),
                    ...($picked === null ? [] : ['client' => $picked->name])]);

                return $record;
            }));
        } catch (ValidationException|AuthorizationException|Conflict $e) {
            $reason = $e instanceof ValidationException ? (collect($e->errors())->flatten()->first() ?? $e->getMessage()) : $e->getMessage();
            // The client picked is rolled back with the rest, so the update is taken as it is stored.
            $fresh = $update->fresh();
            if (in_array($fresh?->state, IncomingUpdate::OPEN, true)) {
                $update->setRawAttributes($fresh->getAttributes(), true);
                activity()->withoutLogs(fn () => $update->forceFill(['reason' => $reason, ...($failOnRefusal ? ['state' => IncomingUpdate::FAILED, 'resolved_at' => now()] : [])])->save());
                Audit::record('incoming_update', $failOnRefusal ? 'failed' : 'refused', $update, ['source' => $update->source, 'record_type' => $update->record_type, 'reason' => $reason]);
            }

            throw $e;
        }
    }

    /**
     * Deletes the record an undone batch created, through its record type's write class, with its source links and field
     * origins, and marks the update applied. One edited or used since the undo was proposed is kept, and refused.
     *
     * @param  array{delete: \Closure(Model): void}  $writer
     *
     * @throws Conflict when the record is gone, edited since or in use
     */
    private function delete(?Actor $actor, IncomingUpdate $update, array $writer, Source $source, ?Organization $picked): Model
    {
        $record = $update->record() ?? throw new Conflict('The record this update deletes is gone.');
        if (($reason = UndoBatch::keptBecause($update->record_type, $record, $update->created_at)) !== null) {
            throw new Conflict($reason);
        }

        Audit::as(app(AuditContext::class)->actorType() ?? 'user', function () use ($writer, $record, $update) {
            $writer['delete']($record);
            foreach ([SourceLink::class, FieldOrigin::class] as $class) {
                $class::withoutGlobalScope(OrganizationScope::class)->where('record_type', $update->record_type)->where('record_id', $record->getKey())->get()->each->delete();
            }
        }, $source->name);

        activity()->withoutLogs(fn () => $update->forceFill(['state' => IncomingUpdate::APPLIED, 'reason' => null, ...self::resolvedBy($actor), 'resolved_at' => now()])->save());
        Audit::record('incoming_update', 'applied', $update, ['source' => $update->source, 'record_type' => $update->record_type, 'values' => RecordTypes::masked($update->record_type, $update->values),
            ...($picked === null ? [] : ['client' => $picked->name])]);

        return $record;
    }

    /**
     * Matches a new record the update proposes against the records of the client picked for it. On a hit nothing new is
     * written: the record is linked to the source, and the update becomes a change to it, left to review with the fields
     * that differ (logged as matched), or marked applied when none does.
     *
     * @return Model|null the record matched, or null when none is
     */
    private function matchedIn(?Actor $actor, IncomingUpdate $update, Organization $picked, Source $source): ?Model
    {
        $match = app(Intake::class)->matched($update->source, $update->record_type, array_map(fn (array $field) => $field['new'], $update->values), $update);
        if ($match === null) {
            return null;
        }
        [$record, $diff] = $match;
        $actorType = app(AuditContext::class)->actorType() ?? 'user';
        if ($update->source_record_id !== null) {
            Audit::as($actorType, fn () => SourceLink::linkRecord($update->source, $update->record_type, $update->source_record_id, $record, self::connectionOf($update)), $source->name);
        }
        $properties = ['source' => $update->source, 'record_type' => $update->record_type, 'values' => RecordTypes::masked($update->record_type, $diff), 'client' => $picked->name];
        if ($diff === []) {
            activity()->withoutLogs(fn () => $update->forceFill(['kind' => 'changed', 'record_id' => $record->getKey(), 'values' => [], 'state' => IncomingUpdate::APPLIED,
                'reason' => null, ...self::resolvedBy($actor), 'resolved_at' => now()])->save());
            Audit::record('incoming_update', 'applied', $update, $properties);
        } else {
            activity()->withoutLogs(fn () => $update->forceFill(['kind' => 'changed', 'record_id' => $record->getKey(), 'values' => $diff])->save());
            Audit::record('incoming_update', 'matched', $update, $properties);
        }

        return $record;
    }

    /** The connection the update came through, or null for none. */
    private static function connectionOf(IncomingUpdate $update): ?int
    {
        return ImportBatch::withoutGlobalScope(OrganizationScope::class)->whereKey($update->import_batch_id)->value('source_connection_id');
    }

    /**
     * Marks the update rejected and writes nothing to its record. Its values are remembered, so the source proposing the
     * same values for the record again proposes nothing.
     *
     * @throws AuthorizationException without incoming.review or the permission to see the record type
     * @throws Conflict when the update is no longer pending or failed
     */
    public function reject(Actor $actor, IncomingUpdate $update): void
    {
        self::authorize($actor, $update);

        DB::transaction(function () use ($actor, $update) {
            $this->lockPending($update);
            activity()->withoutLogs(fn () => $update->forceFill(['state' => IncomingUpdate::REJECTED, ...self::resolvedBy($actor), 'resolved_at' => now()])->save());
            // Rejecting an undo says nothing about what the source sends.
            if (! in_array($update->kind, ['undo', 'delete'], true)) {
                RejectedValue::remember($update);
            }
            Audit::record('incoming_update', 'rejected', $update, ['source' => $update->source, 'record_type' => $update->record_type, 'values' => RecordTypes::masked($update->record_type, $update->values)]);
        });
    }

    /**
     * Who resolved it, the person or the company API token, or neither for the source acting alone.
     *
     * @return array{resolved_by_user_id: ?int, resolved_by_api_token_id: ?int}
     */
    private static function resolvedBy(?Actor $actor): array
    {
        return ['resolved_by_user_id' => $actor instanceof User ? $actor->getKey() : null,
            'resolved_by_api_token_id' => $actor instanceof ApiToken ? $actor->getKey() : null];
    }

    private static function authorize(Actor $actor, IncomingUpdate $update): void
    {
        Authorize::to($actor, 'incoming.review');
        if (! RecordTypes::viewable($actor, $update->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
    }

    private function lockPending(IncomingUpdate $update): void
    {
        $state = IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereKey($update->getKey())->lockForUpdate()->value('state');
        if (! in_array($state, IncomingUpdate::OPEN, true)) {
            throw new Conflict('This update was already '.($state ?? 'removed').'.');
        }
    }
}
