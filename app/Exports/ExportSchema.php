<?php

namespace App\Exports;

use App\Support\DatabaseSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ExportSchema
{
    /**
     * Tables that are sign in machinery, credentials for outside services, billing, staff notes about the company or the
     * exports themselves.
     */
    private const SKIP = ['sessions', 'sign_in_codes', 'known_devices', 'passkeys', 'sign_in_alerts', 'subscriptions',
        'subscription_items', 'data_exports', 'sent_emails', 'storage_connections', 'source_connections', 'oidc_settings', 'geolite_keys',
        'tenant_warnings',
        // The Vault has an encrypted export of its own; nothing of it goes in this one.
        'secrets', 'secret_versions', 'secret_links', 'device_configs'];

    /**
     * The rows of a table that are former records: a column that is set once a record is one, or a column and the
     * value it holds then.
     *
     * @var array<string, string|array{0: string, 1: mixed}>
     */
    private const FORMER = [
        'accessories' => 'archived_at',
        'api_tokens' => 'revoked_at',
        'asset_fields' => 'archived_at',
        'asset_statuses' => 'archived_at',
        'asset_tag_series' => 'archived_at',
        'asset_types' => 'archived_at',
        'assets' => 'disposed_at',
        'checklist_templates' => 'archived_at',
        'checklists' => 'cancelled_at',
        'clusters' => 'archived_at',
        'departments' => 'archived_at',
        'doc_pages' => 'archived_at',
        'doc_spaces' => 'archived_at',
        'employees' => ['account_enabled', false],
        'file_shares' => 'revoked_at',
        'files' => 'archived_at',
        'links' => 'archived_at',
        'locations' => 'archived_at',
        'manufacturers' => 'archived_at',
        'users' => 'deactivated_at',
        'vendors' => 'archived_at',
        'virtual_machines' => 'decommissioned_at',
    ];

    /** Columns named like a former state that are not one, with why. */
    private const NOT_FORMER = [
        'asset_custody.ended_at' => 'A holding that ended is the history of equipment that stays.',
        'files.content_deleted_at' => 'Deleting a file\'s content archives the file.',
        'phone_hand_offs.closed_at' => 'A finished hand off is not a former record.',
    ];

    /** A column whose name says its record is in a former state. */
    private const FORMER_COLUMN = '/(^|_)(archived|cancell?ed|closed|deactivated|decommissioned|deleted|disconnected|disposed|ended|left|removed|retired|revoked|terminated)_at$/';

    /** Required links that keep a former record in the export while a remaining row has it, rather than take the row with it. */
    private const KEEPS = ['assets.asset_type_id', 'assets.status_id'];

    /** Optional links whose row goes with a left out former record: an audit entry is about its subject. */
    private const BELONGS = ['activity_log.subject_id'];

    /**
     * Columns exports from earlier versions carry that this version no longer has, as the table each points at, or null
     * for a plain value. An import still reads them, and a table of which every column is here.
     *
     * @var array<string, array<string, ?string>>
     */
    private const RETIRED = [
        'asset_fields' => ['asset_type_id' => 'asset_types'],
        'doc_folders' => ['public_id' => null, 'organization_id' => 'organizations', 'parent_id' => 'doc_folders', 'name' => null, 'created_at' => null, 'updated_at' => null],
        'doc_pages' => ['folder_id' => 'doc_folders'],
        'locations' => ['manager_employee_id' => 'employees'],
    ];

    /** Tables without a tenant_id whose rows a column names the owning company of. */
    private const OWNER = ['device_models' => 'added_by_company_id'];

    /** Columns that hold secrets. */
    private const SECRET = '/password|secret|token|recovery|_hash$|remember|encrypted|credentials|ciphertext|vault_key/i';

    private readonly DatabaseSchema $schema;

    public function __construct(private readonly ExportRegistry $registry)
    {
        $this->schema = new DatabaseSchema;
    }

    /** @return Collection<int, string> tables with a tenant_id */
    public function owned(): Collection
    {
        return $this->candidates()->filter(fn (string $table) => $this->schema->hasColumn($table, 'tenant_id'))->values();
    }

    /**
     * Tables without a tenant_id whose rows belong to an owned table's rows, with the keys that point there.
     *
     * @return Collection<string, list<array{columns: list<string>, foreign_table: string, foreign_columns: list<string>}>>
     */
    public function children(): Collection
    {
        $owned = $this->owned();

        return $this->candidates()->diff($owned)->mapWithKeys(fn (string $table) => [$table => collect($this->schema->foreignKeys($table))
            ->filter(fn (array $key) => count($key['columns']) === 1 && $owned->contains($key['foreign_table']))->values()->all()])
            ->filter();
    }

    /** @return list<string> */
    public function tables(): array
    {
        return [...$this->owned()->all(), ...$this->children()->keys()->all()];
    }

    /** @return list<string> the tables an export of this version or an earlier one may carry */
    public function importTables(): array
    {
        return array_values(array_unique([...$this->tables(), ...array_keys(self::RETIRED)]));
    }

    /**
     * What each written column of a table is: kept as it is, a pointer to another table's public id, or a polymorphic
     * pointer whose type is in the named column. Columns left out are not in the list.
     *
     * @return Collection<string, array{0: 'keep'|'ref'|'morph', 1: ?string, 2: string}>
     */
    public function plan(string $table): Collection
    {
        $columns = collect($this->schema->columns($table));
        $foreign = collect($this->schema->foreignKeys($table))->filter(fn (array $key) => count($key['columns']) === 1)
            ->mapWithKeys(fn (array $key) => [$key['columns'][0] => $key['foreign_table']]);
        $morphs = $columns->filter(fn ($c) => str_ends_with($c, '_type') && $columns->contains(Str::beforeLast($c, '_type').'_id'))
            ->map(fn ($c) => Str::beforeLast($c, '_type'))->values();

        return $columns->mapWithKeys(function (string $column) use ($foreign, $morphs) {
            return [$column => match (true) {
                preg_match(self::SECRET, $column) === 1, $column === 'tenant_id' => null,
                $column === 'id' => null,
                $foreign->has($column) => $this->schema->hasColumn($foreign[$column], 'public_id') ? ['ref', $foreign[$column], $column] : null,
                $morphs->contains(Str::beforeLast($column, '_id')) && str_ends_with($column, '_id') => ['morph', Str::beforeLast($column, '_id').'_type', $column],
                default => ['keep', null, $column],
            }];
        })->filter();
    }

    /**
     * What an import reads in each column of a table: the plan, and the columns earlier versions exported.
     *
     * @return Collection<string, array{0: 'keep'|'ref'|'morph', 1: ?string, 2: string}>
     */
    public function importPlan(string $table): Collection
    {
        return $this->plan($table)->merge(collect(self::RETIRED[$table] ?? [])->map(fn (?string $target, string $column) => [$target === null ? 'keep' : 'ref', $target, $column]));
    }

    /**
     * Each table's former records, as the column to read and the value it holds for one (null: any value at all).
     *
     * @return array<string, array{0: string, 1: mixed}>
     */
    public function former(): array
    {
        return array_map(fn (string|array $marker) => is_string($marker) ? [$marker, null] : $marker, [...self::FORMER, ...$this->registry->formerMarkers()]);
    }

    /**
     * Columns of exported tables named like a former state that neither marks the table's former records nor is
     * declared as not doing so.
     *
     * @return list<string> as table.column
     */
    public function undeclaredFormer(): array
    {
        $declared = [...array_map(fn (string $table, array $marker) => "{$table}.{$marker[0]}", array_keys($this->former()), $this->former()),
            ...array_keys(self::NOT_FORMER), ...$this->registry->notFormerColumns()];

        return collect($this->tables())->flatMap(fn (string $table) => collect($this->schema->columns($table))
            ->filter(fn (string $column) => preg_match(self::FORMER_COLUMN, $column) === 1)->map(fn (string $column) => "{$table}.{$column}"))
            ->diff($declared)->values()->all();
    }

    /** The column that names the company a row of the table belongs to, when the table has no tenant_id. */
    public function owner(string $table): ?string
    {
        return self::OWNER[$table] ?? null;
    }

    /** @return list<string> required links, as table.column, that keep the former record a remaining row names */
    public function keeps(): array
    {
        return [...self::KEEPS, ...$this->registry->keptLinks()];
    }

    /** Whether a row of the table goes with the record the column names, when that record is left out. */
    public function belongs(string $table, string $column): bool
    {
        return in_array("{$table}.{$column}", self::BELONGS, true)
            || (! $this->schema->nullable($table, $column) && ! in_array("{$table}.{$column}", $this->keeps(), true));
    }

    /** @return list<string> the columns an export of this version or an earlier one may carry */
    public function columns(string $table): array
    {
        return $this->importPlan($table)->keys()->all();
    }

    /** @return Collection<int, string> */
    private function candidates(): Collection
    {
        $skip = [...self::SKIP, ...$this->registry->skipped()];

        return $this->schema->tables()->reject(fn (string $table) => in_array($table, $skip, true) || $table === 'tenants')->values();
    }
}
