<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Audit\AuditContext;
use App\Auth\Actor;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Models\Organization;
use App\Models\RejectedValue;
use App\Models\SourceConnection;
use App\Models\SourceLink;
use App\Models\User;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Where every source hands over rows. Each row is matched to a record of the record type in the client the connection
 * is tied to, else the current client: the record the source linked its id for the row to (in a file, each key the row
 * carries in order, such as "name:West Branch", or its name when it carries none), else by the type's keys. It then
 * becomes an incoming update: a new record, or the fields that differ from the matched one, old beside new. A
 * connection with no client, in a company that manages clients, matches a row for a record a client owns only by its
 * link, in whichever client the linked record is, and proposes any other row as a new record with no client, for
 * someone to pick one, with each value it names proposed with no client too; a record no client owns, and a value on a
 * company list, waits with no client and is applied as it is. A row equal to its record produces no update and links
 * the record to the source, logged. A row that is not UTF-8 or breaks the type's rules is refused with why. A checkbox
 * custom field reads yes or no, true or false and 1 or 0. A blank cell clears nothing, and a column that is no field of
 * the type, nor one of its custom fields keyed `custom.{key}`, is left out. A list value a row names that the company
 * does not have (a make, a location) is proposed as a new record of its own, once, and not again once rejected. A value
 * someone rejected for the record is not proposed again while the source sends it unchanged. A type whose values class
 * says so matches rows and names the source's ids for them its own way (a device model by its make and model together),
 * and refuses a row whose record it may not change. A row matching a record of a type that is only ever added (a seat,
 * a cable) proposes nothing. A row of a file equal to one of the type's CSV template sample rows proposes nothing and is
 * counted skipped. A secret field (a license key) waits encrypted. A full sync (never a file) that sends at least one
 * row proposes marking as left each current person the connection linked and no longer sends, in their own client,
 * never a deletion; a later sync of the same connection that sends or matches the person withdraws such a proposal
 * still waiting, logged. Writes one batch, or finishes the queued batch it is given, logged once, with the connection
 * the rows came through. Needs imports.run; nothing is written to the records themselves, unless the connection has
 * auto-apply on: then each update that needs no client picked, other than a person to mark as left, is applied as it
 * arrives, as the source, list values first, and one its write class refuses stays pending with why.
 *
 * @api
 */
final class Intake
{
    /**
     * @param  iterable<int|string, array<string, ?string>>  $rows  each row's fields, keyed by its row number in a file, or by
     *                                                              the source's own id for the record from any other source
     * @param  ?ImportBatch  $batch  a queued batch to finish, in place of a new one
     * @param  string|null  $matchOn  the one field rows are matched on, in place of the type's keys
     * @param  ?SourceConnection  $connection  the source's connection the rows came through
     * @param  bool  $full  whether the rows are everything a sync source holds, so a linked person it left out is
     *                      proposed as left
     *
     * @throws \InvalidArgumentException when the source or the record type is unknown, rows cannot be matched on the
     *                                   field, or the connection is another source's
     */
    public function __invoke(?Actor $actor, string $source, string $recordType, iterable $rows, ?ImportBatch $batch = null, ?string $matchOn = null, ?SourceConnection $connection = null, bool $full = false): ImportBatch
    {
        $client = $connection?->organization;
        $take = fn () => $this->take($actor, $source, $recordType, $rows, $batch, $matchOn, $connection, $full);

        return $client === null ? $take() : app(Tenancy::class)->inOrganization($client, $take);
    }

    /**
     * Takes the rows in the client in view.
     *
     * @param  iterable<int|string, array<string, ?string>>  $rows
     */
    private function take(?Actor $actor, string $source, string $recordType, iterable $rows, ?ImportBatch $batch, ?string $matchOn, ?SourceConnection $connection, bool $full): ImportBatch
    {
        Authorize::to($actor, 'imports.run');
        $source = app(Sources::class)->get($source);
        if ($connection !== null && $connection->source !== $source->key) {
            throw new \InvalidArgumentException("{$connection->name} is not a connection of {$source->name}.");
        }
        $type = RecordTypes::get($recordType);
        if ($source->kind !== 'file') {
            $type['keys'] = $type['sync_keys'] ?? $type['keys'];
        }
        if ($matchOn !== null) {
            $type['keys'] = in_array($matchOn, $type['match'], true) ? [$matchOn] : throw new \InvalidArgumentException("{$type['label']} cannot be matched on {$matchOn}.");
        }
        $model = RecordWriters::MODELS[$recordType];
        $fields = RecordTypes::fields($recordType);
        $rules = RecordTypes::rules($recordType);
        $attributes = array_map(strtolower(...), $fields);
        $checkboxes = RecordTypes::checkboxes($recordType);

        $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0];
        $refused = [];
        $proposed = [];
        $listed = [];
        $read = 0;
        $skipped = 0;
        $sent = [];
        $seen = [];
        $tenancy = app(Tenancy::class);
        // A connection with no client, in a company that manages clients, proposes a record a client owns in the client of
        // the record a row is linked to, else with no client, and a record no client owns with no client.
        $clientless = $connection !== null && $connection->organization_id === null && $tenancy->tenant()->managesClients();
        $noClient = $clientless && self::clientOwned($model);
        // A sync of people says who is still there and, when it is full, who is gone.
        $leavers = $source->kind !== 'file' && $recordType === 'employees';

        // Proposes the row's update against its record in the client in view.
        $propose = function (int|string $row, array $values, array $sourceIds) use ($source, $connection, $recordType, $model, $type, $checkboxes, $clientless, $noClient, $leavers, $tenancy, &$counts, &$refused, &$proposed, &$listed, &$seen): void {
            $linked = $this->linked($source, $connection, $recordType, $model, $sourceIds);
            $sourceId = $linked[2] ?? (array_values($sourceIds)[0] ?? null);
            [$record, $matchedOn] = $linked ?? $this->match($model, $type, $values);
            if ($record !== null) {
                $seen[$record->getKey()] = true;
            }
            if ($record !== null && isset($type['values']) && method_exists($type['values'], 'refusal') && ($reason = $type['values']::refusal($record)) !== null) {
                $refused[] = ['row' => $row, 'reason' => $reason];

                return;
            }
            // A sync sending a person says they are still there, so a rejected proposal to mark them as left is forgotten.
            $present = $leavers && $record !== null ? ['account_enabled' => '1'] : [];
            // A record of a type that is only ever added is left as it is.
            $diff = $record !== null && ($type['add_only'] ?? false) ? []
                : $this->unrejected($source, $recordType, $record, $sourceId, $values + $present, self::diff($recordType, $type, $record, $values, $checkboxes, $matchedOn), $clientless && ! $noClient);
            if ($diff === []) {
                $counts['unchanged']++;
                if ($linked === null && $record !== null && $sourceId !== null) {
                    $this->link($source, $connection, $recordType, $sourceId, $record);
                }

                return;
            }

            $kind = $record === null ? 'new' : 'changed';
            $counts[$kind]++;
            $row = is_int($row) ? $row : null;
            $client = match (true) {
                $noClient => ['organization_id' => $tenancy->organization()->getKey()],
                $clientless => ['organization_id' => null],
                default => [],
            };
            $proposed[] = ['row' => $row, 'record_type' => $recordType, 'kind' => $kind, 'record_id' => $record?->getKey(),
                'source_record_id' => $sourceId, 'values' => RecordTypes::seal($recordType, $diff), ...$client];
            foreach (isset($type['values']) ? $type['values']::unlisted($diff) : [] as [$list, $name]) {
                // A value on a company list from a connection with no client waits with no client.
                $none = $clientless && ! self::clientOwned(RecordWriters::MODELS[$list]);
                $listed[$none ? 'none' : ($client['organization_id'] ?? 0)][$list][mb_strtolower($name)] ??= ['row' => $row, 'record_type' => $list, 'kind' => 'new', 'record_id' => null,
                    'source_record_id' => "name:{$name}", 'values' => ['name' => ['old' => null, 'new' => $name]], ...($none ? ['organization_id' => null] : $client)];
            }
        };

        foreach ($batch === null ? $rows : self::reporting($rows, $batch) as $row => $cells) {
            $read++;
            $sent[(string) $row] = true;
            $values = [];
            foreach (array_intersect_key($cells, $fields) as $field => $value) {
                $value = is_string($value) ? trim($value) : $value;
                if ($value !== null && $value !== '') {
                    $values[$field] = in_array($field, $checkboxes, true) ? self::checkbox($value) : $value;
                }
            }

            if ($source->kind === 'file' && CsvTemplate::isSample($recordType, $values)) {
                $skipped++;

                continue;
            }

            if (array_filter($values, fn ($value) => is_string($value) && ! mb_check_encoding($value, 'UTF-8')) !== []) {
                $refused[] = ['row' => $row, 'reason' => 'The row has text that is not UTF-8. Save the file as CSV UTF-8.'];

                continue;
            }

            if (isset($type['values'])) {
                $values = $type['values']::clean($values);
            }

            $validator = Validator::make(Arr::undot($values), array_intersect_key($rules, $type['fields'] + $values), [], $attributes);
            if ($validator->fails()) {
                $refused[] = ['row' => $row, 'reason' => $validator->errors()->first()];

                continue;
            }

            $sourceIds = $source->kind === 'file' ? [] : ['' => (string) $row];
            foreach ($source->kind === 'file' ? array_intersect($type['keys'], array_keys($values)) : [] as $key) {
                $sourceIds[$key] = "{$key}:{$values[$key]}";
            }
            if ($source->kind === 'file' && isset($type['values']) && method_exists($type['values'], 'sourceIds')) {
                $sourceIds = $type['values']::sourceIds($values);
            }
            if ($sourceIds === [] && isset($values['name'])) {
                $sourceIds['name'] = "name:{$values['name']}";
            }

            if (! $noClient) {
                $propose($row, $values, $sourceIds);

                continue;
            }
            if (($client = $this->linkedClient($source, $connection, $recordType, $model, $sourceIds)) !== null) {
                $tenancy->inOrganization($client, fn () => $propose($row, $values, $sourceIds));

                continue;
            }

            // Nothing tells which client the row is for, so it is proposed as new and waits for someone to pick one.
            $sourceId = array_values($sourceIds)[0] ?? null;
            $diff = $this->unrejected($source, $recordType, null, $sourceId, $values, array_map(fn ($value) => ['old' => null, 'new' => $value], $values), withoutClient: true);
            if ($diff === []) {
                $counts['unchanged']++;

                continue;
            }
            $counts['new']++;
            $row = is_int($row) ? $row : null;
            $proposed[] = ['row' => $row, 'record_type' => $recordType, 'kind' => 'new', 'record_id' => null,
                'source_record_id' => $sourceId, 'values' => RecordTypes::seal($recordType, $diff), 'organization_id' => null];
            // Each value it names is proposed with no client too: one a client keeps a list of always, one on a company list
            // only when the company lacks it.
            foreach (isset($type['values']) && defined($type['values'].'::LISTS') ? array_intersect_key($type['values']::LISTS, $diff) : [] as $field => [$list]) {
                $name = $diff[$field]['new'];
                if (self::clientOwned(RecordWriters::MODELS[$list]) || $type['values']::listed($field, $name) === null) {
                    $listed['none'][$list][mb_strtolower($name)] ??= ['row' => $row, 'record_type' => $list, 'kind' => 'new', 'record_id' => null,
                        'source_record_id' => "name:{$name}", 'values' => ['name' => ['old' => null, 'new' => $name]], 'organization_id' => null];
                }
            }
        }

        // A list value proposed once waits for its first proposal to be applied or rejected, and one rejected is not proposed again.
        foreach ($listed as $organization => $lists) {
            $withoutClient = $organization === 'none';
            $check = function () use ($source, $lists, $withoutClient, &$counts, &$proposed) {
                foreach ($lists as $list => $entries) {
                    foreach ($entries as $lower => $update) {
                        $name = $update['values']['name']['new'];
                        $pending = $withoutClient ? IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereNull('organization_id') : IncomingUpdate::query();
                        if ($this->unrejected($source, $list, null, $update['source_record_id'], ['name' => $name], $update['values'], $withoutClient) !== []
                            && ! $pending->where('record_type', $list)->whereIn('state', IncomingUpdate::OPEN)
                                ->whereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT(`values`, '$.name.new'))) = ?", [$lower])->exists()) {
                            $counts['new']++;
                            $proposed[] = $update;
                        }
                    }
                }
            };
            is_int($organization) && $organization !== 0 ? $tenancy->inOrganization(Organization::query()->findOrFail($organization), $check) : $check();
        }

        if ($skipped > 0) {
            $counts['skipped'] = $skipped;
        }
        // A sync withdraws its connection's waiting proposal to mark as left of a person it sent or matched.
        if ($leavers) {
            $this->withdrawMissing($source, $connection, $clientless, $sent, $seen);
        }
        // Only a full sync that sent at least one row says who is gone: an empty one more likely failed than emptied out.
        if ($leavers && $full && $read > 0) {
            $missing = $this->missing($source, $connection, $clientless, $sent, $seen);
            $counts['missing'] = count($missing);
            array_push($proposed, ...$missing);
        }

        $batch = DB::transaction(function () use ($actor, $source, $recordType, $counts, $refused, $proposed, $read, $batch, $connection, $clientless) {
            $batch ??= (new ImportBatch)->forceFill(['source' => $source->key, 'record_type' => $recordType, 'started_by_user_id' => $actor instanceof User ? $actor->getKey() : null,
                ...($clientless ? ['organization_id' => null] : [])]);
            $batch->forceFill(['counts' => $counts, 'refused' => $refused, 'state' => 'done', 'progress' => $read,
                ...($connection === null ? [] : ['source_connection_id' => $connection->getKey()])])->save();

            foreach ($proposed as $update) {
                (new IncomingUpdate)->forceFill([...$update, 'import_batch_id' => $batch->getKey(), 'source' => $source->key])->save();
            }

            return $batch;
        });

        if ($connection?->auto_apply === true) {
            $this->autoApply($batch);
        }

        return $batch;
    }

    /**
     * The record of the record type the values match in the client in view, by the type's keys, and the fields that
     * differ from it, old beside new (none for a type that is only ever added), each secret field encrypted; or null when
     * none matches. Secret fields among the values are given encrypted.
     *
     * @param  array<string, string>  $values
     * @return array{0: Model, 1: array<string, array{old: ?string, new: string}>}|null
     *
     * @internal
     */
    public function matched(string $source, string $recordType, array $values): ?array
    {
        $type = RecordTypes::get($recordType);
        if (app(Sources::class)->get($source)->kind !== 'file') {
            $type['keys'] = $type['sync_keys'] ?? $type['keys'];
        }
        $values = RecordTypes::open($recordType, $values);
        [$record, $matchedOn] = $this->match(RecordWriters::MODELS[$recordType], $type, $values);
        if ($record === null) {
            return null;
        }

        return [$record, ($type['add_only'] ?? false) ? [] : RecordTypes::seal($recordType, self::diff($recordType, $type, $record, $values, RecordTypes::checkboxes($recordType), $matchedOn))];
    }

    /**
     * The fields whose values differ from the record's, old beside new (every value, for no record), leaving out the
     * one the record was matched on.
     *
     * @param  array<string, mixed>  $type
     * @param  array<string, string>  $values
     * @param  list<string>  $checkboxes
     * @return array<string, array{old: ?string, new: string}>
     *
     * @internal
     */
    public static function diff(string $recordType, array $type, ?Model $record, array $values, array $checkboxes, ?string $matchedOn): array
    {
        $diff = [];
        foreach ($values as $field => $value) {
            $old = $record === null ? null : RecordTypes::current($recordType, $record, $field, $checkboxes);
            if ($old !== $value && ! (isset($type['values']) && $type['values']::same($field, $old, $value))) {
                $diff[$field] = ['old' => $old, 'new' => $value];
            }
        }
        if ($matchedOn !== null) {
            unset($diff[$matchedOn]);
        }

        return $diff;
    }

    /**
     * Whether records of the model belong to a client.
     *
     * @param  class-string<Model>  $model
     */
    private static function clientOwned(string $model): bool
    {
        return in_array(BelongsToOrganization::class, class_uses_recursive($model), true);
    }

    /**
     * Applies each update of the batch that needs no client picked, other than a person to mark as left, as its source,
     * the list values it proposes before the records that wait for them. One refused stays pending with why, and the
     * rest still apply.
     */
    private function autoApply(ImportBatch $batch): void
    {
        $apply = app(ApplyIncomingUpdate::class);
        $updates = IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->where('import_batch_id', $batch->getKey())
            ->where('state', IncomingUpdate::PENDING)->where('kind', '!=', IncomingUpdate::STATUS)->orderBy('id')->get()->reject(fn (IncomingUpdate $update) => $update->needsClient())
            ->sortBy(fn (IncomingUpdate $update) => $update->record_type === $batch->record_type ? 1 : 0);
        foreach ($updates as $update) {
            try {
                $apply->autoApply($update);
            } catch (ValidationException|AuthorizationException|Conflict) {
                continue;
            }
        }
    }

    /**
     * The record the source linked one of the row's ids to through the connection, trying them in order, with the key
     * that id was made from and the id itself, or null when nothing is linked. The link is marked seen.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $sourceIds  the source's ids for the row, by the key each was made from
     * @return array{0: Model, 1: ?string, 2: string}|null
     */
    private function linked(Source $source, ?SourceConnection $connection, string $recordType, string $model, array $sourceIds): ?array
    {
        foreach ($sourceIds as $key => $sourceId) {
            $link = SourceLink::query()->where('source', $source->key)->where('source_connection_id', $connection?->getKey())->where('record_type', $recordType)->where('external_id', $sourceId)->first();
            $record = $link === null ? null : $model::query()->whereKey($link->record_id)->first();
            if ($record !== null) {
                $link->forceFill(['last_seen_at' => now()])->save();

                return [$record, $key === '' ? null : $key, $sourceId];
            }
        }

        return null;
    }

    /**
     * The client of the record the source linked one of the row's ids to through the connection, in any of the company's
     * clients, or null when nothing is linked.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, string>  $sourceIds
     */
    private function linkedClient(Source $source, SourceConnection $connection, string $recordType, string $model, array $sourceIds): ?Organization
    {
        foreach ($sourceIds as $sourceId) {
            $link = SourceLink::withoutGlobalScope(OrganizationScope::class)->where('source', $source->key)->where('source_connection_id', $connection->getKey())->where('record_type', $recordType)->where('external_id', $sourceId)->first();
            if ($link !== null && $model::query()->withoutGlobalScope(OrganizationScope::class)->whereKey($link->record_id)->where('organization_id', $link->organization_id)->exists()) {
                return $link->organization;
            }
        }

        return null;
    }

    /**
     * A proposal to mark as left each current person the source linked through the connection whom this sync neither
     * sent nor matched, in that person's own client, unless one is already waiting for them or someone rejected it. A
     * connection with no client, in a company that manages clients, covers the people it linked in every client.
     *
     * @param  array<string, true>  $sent  the source's ids for the rows it sent
     * @param  array<int, true>  $seen  the keys of the records those rows matched
     * @return list<array<string, mixed>>
     */
    private function missing(Source $source, ?SourceConnection $connection, bool $clientless, array $sent, array $seen): array
    {
        $links = $this->peopleLinks($source, $connection, $clientless)
            ->reject(fn (SourceLink $link) => isset($sent[$link->external_id]) || isset($seen[$link->record_id]));
        $proposed = [];
        foreach ($links->groupBy('organization_id') as $inClient) {
            $check = function () use ($source, $inClient, $clientless, &$proposed) {
                foreach ($inClient as $link) {
                    $employee = isset($proposed[$link->record_id]) ? null : Employee::query()->whereKey($link->record_id)->where('account_enabled', true)->first();
                    if ($employee === null || IncomingUpdate::query()->where('source', $source->key)->where('record_type', 'employees')
                        ->where('kind', IncomingUpdate::STATUS)->where('record_id', $employee->getKey())->whereIn('state', IncomingUpdate::OPEN)->exists()) {
                        continue;
                    }
                    $diff = $this->unrejected($source, 'employees', $employee, null, ['account_enabled' => '0'], ['account_enabled' => ['old' => '1', 'new' => '0']]);
                    if ($diff !== []) {
                        $proposed[$employee->getKey()] = ['row' => null, 'record_type' => 'employees', 'kind' => IncomingUpdate::STATUS,
                            'record_id' => $employee->getKey(), 'source_record_id' => null, 'values' => $diff,
                            ...($clientless ? ['organization_id' => $link->organization_id] : [])];
                    }
                }
            };
            $clientless ? app(Tenancy::class)->inOrganization($inClient->first()->organization, $check) : $check();
        }

        return array_values($proposed);
    }

    /**
     * Withdraws each waiting proposal from the source's connection to mark as left a person this sync sent or matched,
     * logged on the proposal as coming through the source.
     *
     * @param  array<string, true>  $sent  the source's ids for the rows it sent
     * @param  array<int, true>  $seen  the keys of the records those rows matched
     */
    private function withdrawMissing(Source $source, ?SourceConnection $connection, bool $clientless, array $sent, array $seen): void
    {
        $present = $this->peopleLinks($source, $connection, $clientless)->filter(fn (SourceLink $link) => isset($sent[$link->external_id]))
            ->pluck('record_id')->merge(array_keys($seen))->unique()->values()->all();
        if ($present === []) {
            return;
        }
        $batches = ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('source', $source->key)
            ->where('source_connection_id', $connection?->getKey())->select('id');
        $waiting = ($clientless ? IncomingUpdate::withoutGlobalScope(OrganizationScope::class) : IncomingUpdate::query())
            ->where('source', $source->key)->where('record_type', 'employees')->where('kind', IncomingUpdate::STATUS)
            ->whereIn('state', IncomingUpdate::OPEN)->whereIn('record_id', $present)->whereIn('import_batch_id', $batches)->get();
        foreach ($waiting as $update) {
            Audit::as(self::actorType(), function () use ($update) {
                activity()->withoutLogs(fn () => $update->delete());
                Audit::record('incoming_update', 'withdrawn', $update, ['source' => $update->source, 'record_type' => $update->record_type, 'values' => $update->values]);
            }, $source->name);
        }
    }

    /**
     * The links the source made to people through the connection, in the client in view, or in every client for a
     * connection with no client.
     *
     * @return Collection<int, SourceLink>
     */
    private function peopleLinks(Source $source, ?SourceConnection $connection, bool $clientless): Collection
    {
        return ($clientless ? SourceLink::withoutGlobalScope(OrganizationScope::class) : SourceLink::query())
            ->where('source', $source->key)->where('source_connection_id', $connection?->getKey())->where('record_type', 'employees')->get();
    }

    /** Who the entries the intake writes itself are logged as: the person signed in, else the source acting on its own. */
    private static function actorType(): string
    {
        return app(AuditContext::class)->actorType() ?? (Auth::check() ? 'user' : 'source');
    }

    /** Links a record the row matched to the source by the source's own id for it, logged as coming through the source. */
    private function link(Source $source, ?SourceConnection $connection, string $recordType, string $sourceId, Model $record): void
    {
        Audit::as(self::actorType(), function () use ($source, $connection, $recordType, $sourceId, $record) {
            SourceLink::linkRecord($source->key, $recordType, $sourceId, $record, $connection?->getKey());
        }, $source->name);
    }

    /**
     * The changes left once those someone rejected for the record, and the source sends again unchanged, are dropped:
     * the fields of a changed record one by one, a new record only when every value is unchanged. A remembered field the
     * source now sends differently is forgotten (for a new record, all of them), logged as coming through the source.
     * Without a client, only what was rejected while the update had none counts.
     *
     * @param  array<string, string>  $values  the row's values
     * @param  array<string, array{old: ?string, new: string}>  $diff
     * @return array<string, array{old: ?string, new: string}>
     */
    private function unrejected(Source $source, string $recordType, ?Model $record, ?string $sourceId, array $values, array $diff, bool $withoutClient = false): array
    {
        $memory = RejectedValue::of($source->key, $recordType, $record?->getKey(), $record === null ? $sourceId : null, $withoutClient);
        if ($memory === null) {
            return $diff;
        }
        // Remembered secret values are held encrypted, so they are compared, and kept, as they read.
        $opened = RecordTypes::open($recordType, $memory->values);
        $remembered = $opened;
        $unchanged = array_filter($diff, fn (array $change, string $field) => ($remembered[$field] ?? null) === $change['new'], ARRAY_FILTER_USE_BOTH);
        if ($record === null) {
            [$diff, $remembered] = count($unchanged) === count($diff) ? [[], $remembered] : [$diff, []];
        } else {
            $diff = array_diff_key($diff, $unchanged);
            $remembered = array_filter($remembered, fn ($value, $field) => ! array_key_exists($field, $values) || $values[$field] === $value, ARRAY_FILTER_USE_BOTH);
        }
        if ($remembered !== $opened) {
            $kept = array_intersect_key($memory->values, $remembered);
            Audit::as(self::actorType(), fn () => $kept === [] ? $memory->delete() : $memory->forceFill(['values' => $kept])->save(), $source->name);
        }

        return $diff;
    }

    /**
     * The record a row is for, and the key it matched on: tried key by key in order, among the row's keys. A record
     * found by a later key must have no value for an earlier key the row carries, since that value matched nothing.
     *
     * @param  class-string<Model>  $model
     * @param  array{keys: list<string>, values?: class-string<IncomingEquipment>}  $type
     * @param  array<string, string>  $values
     * @return array{0: ?Model, 1: ?string}
     */
    private function match(string $model, array $type, array $values): array
    {
        if (isset($type['values']) && method_exists($type['values'], 'matching')) {
            return $type['values']::matching($values);
        }
        $tried = [];
        foreach ($type['keys'] as $key) {
            if (! isset($values[$key])) {
                continue;
            }
            $query = $model::query();
            if (isset($type['values'])) {
                $type['values']::whereValue($query, $key, $values[$key]);
            } else {
                $query->where($key, $values[$key]);
            }
            foreach ($tried as $earlier) {
                isset($type['values']) ? $type['values']::whereBlank($query, $earlier) : $query->where(fn ($q) => $q->whereNull($earlier)->orWhere($earlier, ''));
            }
            if (($record = $query->first()) !== null) {
                return [$record, $key];
            }
            $tried[] = $key;
        }

        return [null, null];
    }

    /**
     * Passes the rows through, saving on the batch every hundred rows how many have been read. Each save commits on its
     * own, outside the transaction that writes the batch, so a page polling the batch sees it.
     *
     * @param  iterable<int, array<string, ?string>>  $rows
     * @return Generator<int, array<string, ?string>>
     */
    private static function reporting(iterable $rows, ImportBatch $batch): Generator
    {
        $read = 0;
        foreach ($rows as $row => $cells) {
            yield $row => $cells;
            if (++$read % 100 === 0) {
                ImportBatch::query()->whereKey($batch->getKey())->update(['progress' => $read]);
            }
        }
    }

    /**
     * A checkbox cell as "1" or "0" when it says yes or no (true, false, 1 or 0 too, case aside); anything else as is.
     *
     * @internal
     */
    public static function checkbox(mixed $value): mixed
    {
        return match (is_string($value) ? Str::lower($value) : $value) {
            'yes', 'true', '1' => '1',
            'no', 'false', '0' => '0',
            default => $value,
        };
    }
}
