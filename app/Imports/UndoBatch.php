<?php

namespace App\Imports;

use App\Audit\Audit;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Writes\Authorize;
use App\Writes\Conflict;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Undoes an applied batch, spreadsheet imports included, by proposing incoming updates that reverse it, in a batch of
 * their own, for someone to apply or reject like any others. A record the batch changed, or one it ended (a person
 * marked as left, a service canceled), gets its old values back (an undo update), each field showing the value it holds
 * now, which differs from the one the batch wrote when it was changed after the import; a field already back to its old
 * value is left out. A record the batch created is deleted (a delete update), unless it was edited after the import
 * (equipment changing hands counts) or another record uses it, which keeps it and lists it on the undo with why; a
 * record only a kept record uses is kept too, and applying a delete checks both again. Needs incoming.review,
 * imports.run and the permission to see the batch's record type, and none of the permissions to write its records;
 * reverses only the record types the person may see, and is logged on the batch it undoes. An undo is never undone, and
 * a batch is undone again only once its undo has nothing waiting.
 *
 * @api
 */
final class UndoBatch
{
    public const KEPT_EDITED = 'It was edited after the import, so it is kept.';

    public const KEPT_USED = 'Other records use it, so it is kept.';

    /**
     * What uses a record of each type: each table and the column in it naming the record, and for a link table, the
     * table of the record on its other side and the column naming that one.
     *
     * @var array<string, list<array{0: string, 1: string, 2?: string, 3?: string}>>
     */
    private const USES = [
        'locations' => [['assets', 'location_id'], ['employees', 'location_id'], ['clusters', 'location_id'], ['circuits', 'a_location_id'], ['circuits', 'z_location_id'],
            ['rooms', 'location_id'], ['racks', 'location_id'], ['location_subnet', 'location_id', 'subnets', 'subnet_id'], ['location_vlan', 'location_id', 'vlans', 'vlan_id']],
        'departments' => [['assets', 'department_id'], ['employees', 'department_id']],
        'accessories' => [],
        'vendors' => [['assets', 'vendor_id'], ['assets', 'disposal_vendor_id'], ['circuits', 'vendor_id'], ['virtual_machines', 'vendor_id'], ['services', 'vendor_id'],
            ['licenses', 'vendor_id'], ['warranty_contracts', 'vendor_id'], ['contacts', 'vendor_id'], ['vendor_contacts', 'vendor_id']],
        'asset_types' => [['assets', 'asset_type_id'], ['asset_field_asset_type', 'asset_type_id', 'asset_fields', 'asset_field_id']],
        'manufacturers' => [['assets', 'manufacturer_id']],
        'asset_statuses' => [['assets', 'status_id'], ['asset_custody', 'status_id', 'assets', 'asset_id']],
        'employees' => [['asset_custody', 'employee_id', 'assets', 'asset_id'], ['license_seats', 'employee_id'], ['changes', 'requested_by_employee_id']],
        'assets' => [['connections', 'a_asset_id'], ['connections', 'z_asset_id'], ['power_feeds', 'asset_id'], ['power_feeds', 'source_asset_id'], ['device_configs', 'asset_id'],
            ['circuits', 'a_asset_id'], ['circuits', 'z_asset_id'], ['virtual_machines', 'host_asset_id'], ['published_services', 'asset_id'], ['license_seats', 'asset_id'],
            ['ip_addresses', 'asset_id'], ['checklist_items', 'asset_id'], ['ports', 'asset_id'], ['lags', 'asset_id'], ['asset_share_codes', 'asset_id']],
        'device_models' => [['assets', 'device_model_id'], ['device_model_images', 'device_model_id']],
        'software' => [['licenses', 'software_id']],
        'licenses' => [['license_seats', 'license_id']],
        'license_seats' => [],
        'services' => [['doc_page_service', 'service_id']],
        'clusters' => [['virtual_machines', 'cluster_id'], ['assets', 'cluster_id']],
        'links' => [['link_subjects', 'link_id']],
        'vlans' => [['subnets', 'vlan_id'], ['ports', 'native_vlan_id'], ['port_vlan', 'vlan_id']],
        'subnets' => [['ip_addresses', 'subnet_id'], ['ip_ranges', 'subnet_id'], ['circuits', 'subnet_id']],
        'ip_addresses' => [],
        'racks' => [['assets', 'rack_id'], ['rack_items', 'rack_id']],
        'circuits' => [['connections', 'a_circuit_id'], ['connections', 'z_circuit_id'], ['circuits', 'upstream_circuit_id'], ['circuits', 'replaces_circuit_id'], ['published_services', 'circuit_id']],
        'virtual_machines' => [['license_seats', 'virtual_machine_id'], ['ip_addresses', 'virtual_machine_id']],
        'connections' => [],
    ];

    /** Tables of a record's history: putting the record back leaves its rows, and only deleting it removes them. */
    private const HISTORY = ['asset_custody'];

    /**
     * Rows that change with a record of each type without marking it updated: each table and the column in it naming the
     * record. One written after the import counts as an edit.
     *
     * @var array<string, list<array{0: string, 1: string}>>
     */
    private const EDITED_WITH = ['assets' => [['asset_custody', 'asset_id']]];

    /**
     * What may name a record of any type by its type and key: each table and the prefix of its type and id columns, and
     * for a link table, the table of the record on its other side and the column naming that one.
     *
     * @var list<array{0: string, 1: string, 2?: string, 3?: string}>
     */
    private const LINKED_FROM = [['tasks', 'subject'], ['checklists', 'subject'], ['change_targets', 'subject'], ['secret_links', 'linkable'], ['file_subjects', 'subject'],
        ['link_subjects', 'subject', 'links', 'link_id']];

    /**
     * Proposes the updates that reverse the batch, and returns the batch holding them.
     *
     * @throws AuthorizationException without incoming.review, imports.run or the permission to see the batch's record type
     * @throws Conflict when the batch is an undo, its undo still has updates waiting, or nothing it applied is left to undo
     */
    public function __invoke(User $user, ImportBatch $batch): ImportBatch
    {
        Authorize::to($user, 'incoming.review');
        Authorize::to($user, 'imports.run');
        if (! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }
        if ($batch->undoes_import_batch_id !== null) {
            throw new Conflict('An undo cannot be undone.');
        }

        return DB::transaction(function () use ($user, $batch) {
            ImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first() ?? throw new AuthorizationException('You do not have permission to do that.');
            $undos = ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('undoes_import_batch_id', $batch->getKey())->select('id');
            if (IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->whereIn('import_batch_id', $undos)->whereIn('state', IncomingUpdate::OPEN)->exists()) {
                throw new Conflict('The undo of this batch is waiting for review.');
            }

            $applied = IncomingUpdate::withoutGlobalScope(OrganizationScope::class)->where('import_batch_id', $batch->getKey())->where('state', IncomingUpdate::APPLIED)
                ->whereIn('kind', ['new', 'changed', IncomingUpdate::STATUS])->whereIn('record_type', RecordTypes::viewableBy($user))->orderBy('id')->get()->keyBy('id');
            $records = $applied->mapWithKeys(fn (IncomingUpdate $update) => [$update->getKey() => $update->record()])->filter();
            $restores = $applied->whereIn('kind', ['changed', IncomingUpdate::STATUS])->filter(fn (IncomingUpdate $update) => $records->has($update->getKey()))
                ->mapWithKeys(fn (IncomingUpdate $update) => [$update->getKey() => self::restored($update, $records[$update->getKey()])])->filter();
            $created = $applied->where('kind', 'new')->filter(fn (IncomingUpdate $update) => $records->has($update->getKey()));
            // A created record is kept when edited, or used by a record the undo neither deletes nor puts back, until no more are.
            $reasons = [];
            do {
                $deleted = $created->reject(fn (IncomingUpdate $update) => isset($reasons[$update->getKey()]))
                    ->groupBy('record_type')->map(fn ($updates) => $updates->pluck('record_id')->all())->all();
                $restored = $applied->filter(fn (IncomingUpdate $update) => $restores->has($update->getKey()))
                    ->groupBy('record_type')->map(fn ($updates) => $updates->pluck('record_id')->all())->all();
                $more = false;
                foreach ($created->reject(fn (IncomingUpdate $update) => isset($reasons[$update->getKey()])) as $update) {
                    $reason = self::keptBecause($update->record_type, $records[$update->getKey()], $update->resolved_at, $deleted, $restored);
                    if ($reason !== null) {
                        $reasons[$update->getKey()] = $reason;
                        $more = true;
                    }
                }
            } while ($more);
            $reverse = [];
            $kept = [];
            foreach ($applied as $update) {
                if ($restores->has($update->getKey())) {
                    $reverse[] = [$update, 'undo', $restores[$update->getKey()]];
                } elseif (isset($reasons[$update->getKey()])) {
                    $kept[] = ['record' => self::label($update->record_type, $records[$update->getKey()]), 'reason' => $reasons[$update->getKey()]];
                } elseif ($created->has($update->getKey())) {
                    $reverse[] = [$update, 'delete', self::removed($update, $records[$update->getKey()])];
                }
            }
            if ($reverse === [] && $kept === []) {
                throw new Conflict('Nothing this batch applied is left to undo.');
            }

            $undo = (new ImportBatch)->forceFill(['source' => $batch->source, 'record_type' => $batch->record_type, 'started_by_user_id' => $user->getKey(),
                'organization_id' => $batch->organization_id, 'undoes_import_batch_id' => $batch->getKey(), 'state' => 'completed',
                'counts' => ['new' => 0, 'changed' => count(array_filter($reverse, fn (array $one) => $one[1] === 'undo')), 'unchanged' => 0,
                    'delete' => count(array_filter($reverse, fn (array $one) => $one[1] === 'delete'))],
                'refused' => [], 'kept' => $kept]);
            $undo->save();
            foreach ($reverse as [$update, $kind, $values]) {
                (new IncomingUpdate)->forceFill(['tenant_id' => $update->tenant_id, 'organization_id' => $update->organization_id, 'import_batch_id' => $undo->getKey(),
                    'source' => $update->source, 'record_type' => $update->record_type, 'record_id' => $update->record_id, 'kind' => $kind, 'row' => $update->row,
                    'values' => $values])->save();
            }
            Audit::record('import_batch', 'undone', $batch, ['undo' => $undo->public_id, 'reversed' => count($reverse), 'kept' => $kept]);

            return $undo;
        });
    }

    /**
     * Why a record a batch created is kept rather than deleted: it was edited after the time given, or another record
     * uses it; or null when neither. A record to be deleted is not counted as using it, nor is one to be put back, except
     * through its history, which stays.
     *
     * @param  array<string, list<int>>  $deleted  record ids by record type
     * @param  array<string, list<int>>  $restored  record ids by record type
     *
     * @internal
     */
    public static function keptBecause(string $recordType, Model $record, ?DateTimeInterface $since, array $deleted = [], array $restored = []): ?string
    {
        $updated = $record->usesTimestamps() ? $record->getAttribute($record->getUpdatedAtColumn()) : null;
        if ($since !== null && $updated !== null && $updated > $since) {
            return self::KEPT_EDITED;
        }
        foreach (self::EDITED_WITH[$recordType] ?? [] as [$table, $column]) {
            if ($since !== null && DB::table($table)->where($column, $record->getKey())->where('updated_at', '>', $since)->exists()) {
                return self::KEPT_EDITED;
            }
        }
        $uses = [...array_map(fn (array $use) => [DB::table($use[0])->where($use[1], $record->getKey()), $use], self::USES[$recordType] ?? []),
            ...array_map(fn (array $use) => [DB::table($use[0])->where("{$use[1]}_type", $record->getMorphClass())->where("{$use[1]}_id", $record->getKey()), $use], self::LINKED_FROM)];
        if ($recordType === 'employees') {
            // Employee fields hold public ids among a location's custom values.
            $uses[] = [DB::table('locations')->whereRaw("json_search(custom, 'one', ?) is not null", [$record->getAttribute('public_id')]), ['locations', 'custom']];
        }
        foreach ($uses as [$query, $use]) {
            [$owner, $ownerColumn] = [$use[2] ?? $use[0], $use[3] ?? 'id'];
            $except = in_array($use[0], self::HISTORY, true) ? $deleted : array_merge_recursive($deleted, $restored);
            if ($query->when(($except[$owner] ?? []) !== [], fn ($query) => $query->whereNotIn($ownerColumn, $except[$owner]))->exists()) {
                return self::KEPT_USED;
            }
        }

        return null;
    }

    /**
     * Each field of a changed record whose value the batch wrote is not its old one now: what it holds now, its old
     * value, and the value the batch wrote, secret fields sealed.
     *
     * @return array<string, array{old: ?string, new: ?string, applied: ?string}>
     */
    private static function restored(IncomingUpdate $update, Model $record): array
    {
        $type = $update->record_type;
        $checkboxes = RecordTypes::checkboxes($type);
        $old = RecordTypes::open($type, array_map(fn (array $field) => $field['old'], $update->values));
        $new = RecordTypes::open($type, array_map(fn (array $field) => $field['new'], $update->values));
        $class = RecordTypes::get($type)['values'] ?? null;
        $values = [];
        foreach ($update->values as $field => $value) {
            $now = RecordTypes::current($type, $record, $field, $checkboxes);
            if ($class !== null && method_exists($class, 'undone')) {
                $back = $class::undone($field, $now, $old[$field], $new[$field]);
                if ($back !== $now) {
                    $values[$field] = ['old' => $now, 'new' => $back, 'applied' => $new[$field]];
                }
            } elseif (! RecordTypes::same($type, $field, $now, $old[$field])) {
                $values[$field] = ['old' => $now, 'new' => $old[$field], 'applied' => $new[$field]];
            }
        }

        return RecordTypes::seal($type, $values);
    }

    /**
     * What a created record holds now in each field the batch wrote, secret fields sealed.
     *
     * @return array<string, array{old: ?string, new: null}>
     */
    private static function removed(IncomingUpdate $update, Model $record): array
    {
        $checkboxes = RecordTypes::checkboxes($update->record_type);
        $values = [];
        foreach (array_keys($update->values) as $field) {
            $values[$field] = ['old' => RecordTypes::current($update->record_type, $record, $field, $checkboxes), 'new' => null];
        }

        return RecordTypes::seal($update->record_type, $values);
    }

    /** The record as a person names it: its type, then its name, else its first key with that key's label ("Equipment Serial number SN-9"). */
    private static function label(string $recordType, Model $record): string
    {
        $type = RecordTypes::get($recordType);
        if (isset($type['values']) && method_exists($type['values'], 'described')) {
            return "{$type['label']} {$type['values']::described($record)}";
        }
        foreach (array_unique(['name', ...$type['keys']]) as $field) {
            $value = (string) $record->getAttribute($field);
            if ($value !== '') {
                return $field === 'name' ? "{$type['label']} {$value}" : "{$type['label']} {$type['fields'][$field]} {$value}";
            }
        }

        return $type['label'];
    }
}
