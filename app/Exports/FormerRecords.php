<?php

namespace App\Exports;

use App\Assets\FieldKind;
use App\Support\DatabaseSchema;
use Closure;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;

/**
 * The rows a company export leaves out when it leaves out former records: each table's former records, and every row
 * that belongs to a left out one.
 */
final class FormerRecords
{
    /** @var array<string, array<int, true>> left out ids, by table */
    private array $out = [];

    /** @var array<string, array<int, true>> former records kept because a remaining row has them, by table */
    private array $kept = [];

    /** @var array<string, array<string, ?string>> the table each polymorphic type names, by table and type column */
    private array $types = [];

    /** @var array<string, array<string, int>> links written empty because they named a left out record, by table and column */
    private array $emptied = [];

    /** @var array{fields: array<string, true>, people: array<string, true>}|null the Employee fields on locations and the left out employees, by key and public id */
    private ?array $named = null;

    private readonly DatabaseSchema $database;

    /** @param  Closure(string): Builder  $rows  the company's rows of a table */
    public function __construct(private readonly ExportSchema $schema, private readonly Closure $rows)
    {
        $this->database = new DatabaseSchema;
    }

    /**
     * Finds every left out row: the set grows until no row belongs to one outside it, then the former records a
     * remaining row keeps are kept and the set is found again, until none is.
     */
    public function find(): void
    {
        $tables = array_filter($this->schema->tables(), fn (string $table) => $this->database->hasColumn($table, 'id'));
        do {
            $this->out = [];
            do {
                $grew = false;
                foreach ($tables as $table) {
                    $leaving = $this->leaving($table);
                    if ($leaving === null) {
                        continue;
                    }
                    $query = ($this->rows)($table)->where($leaving)
                        ->when($this->kept[$table] ?? [], fn (Builder $q, array $ids) => $q->whereNotIn('id', array_keys($ids)));
                    foreach ($query->pluck('id') as $id) {
                        if (! isset($this->out[$table][(int) $id])) {
                            $this->out[$table][(int) $id] = true;
                            $grew = true;
                        }
                    }
                }
            } while ($grew);
        } while ($this->keep());
    }

    /** Keeps the left out records a remaining row names through a link that keeps them; false when there are none. */
    private function keep(): bool
    {
        $kept = false;
        foreach ($this->schema->keeps() as $link) {
            [$table, $column] = explode('.', $link);
            $target = $this->schema->plan($table)->get($column)[1] ?? null;
            if ($target === null || ($this->out[$target] ?? []) === []) {
                continue;
            }
            $named = ($this->rows)($table)->whereIn($column, array_keys($this->out[$target]))
                ->when($this->out[$table] ?? [], fn (Builder $q, array $ids) => $q->whereNotIn('id', array_keys($ids)))->distinct()->pluck($column);
            foreach ($named as $id) {
                $this->kept[$target][(int) $id] = true;
                $kept = true;
            }
        }

        return $kept;
    }

    /** Leaves the table's left out rows out of the query. */
    public function exclude(Builder $query, string $table): void
    {
        if ($this->database->hasColumn($table, 'id')) {
            $query->when($this->out[$table] ?? [], fn (Builder $q, array $ids) => $q->whereNotIn('id', array_keys($ids)));
        } elseif (($leaving = $this->leaving($table)) !== null) {
            $query->whereNot($leaving);
        }
    }

    /**
     * Whether a remaining row's link names a left out record, which is then written empty and counted.
     *
     * @param  string  $target  the table the link names
     */
    public function empties(string $table, string $column, ?string $target, mixed $id): bool
    {
        if ($target === null || $id === null || ! isset($this->out[$target][(int) $id])) {
            return false;
        }
        $this->emptied[$table][$column] = ($this->emptied[$table][$column] ?? 0) + 1;

        return true;
    }

    /**
     * A location's custom values without the Employee fields that name a left out employee, each counted as a link
     * written empty.
     */
    public function emptyEmployeeFields(?string $custom): ?string
    {
        $this->named ??= [
            'fields' => ($this->rows)('asset_fields')->where('applies_to', 'location')->where('kind', FieldKind::Employee->value)->pluck('key')->mapWithKeys(fn (string $key) => [$key => true])->all(),
            'people' => ($this->rows)('employees')->whereIn('id', array_keys($this->out['employees'] ?? []))->pluck('public_id')->mapWithKeys(fn (string $id) => [$id => true])->all(),
        ];
        $values = json_decode($custom ?? '', true);
        $left = array_filter(array_intersect_key(is_array($values) ? $values : [], $this->named['fields']), fn (mixed $id) => is_string($id) && isset($this->named['people'][$id]));
        if ($left === []) {
            return $custom;
        }
        $this->emptied['locations']['custom'] = ($this->emptied['locations']['custom'] ?? 0) + count($left);
        $values = array_diff_key($values, $left);

        return $values === [] ? null : json_encode($values, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array<string, int>> links written empty, by table and column */
    public function emptied(): array
    {
        return $this->emptied;
    }

    /** The conditions that leave a row of the table out, or null when none can. */
    private function leaving(string $table): ?Closure
    {
        $conditions = [];
        if ([$column, $value] = $this->schema->former()[$table] ?? null) {
            $conditions[] = fn (Builder $q) => $value === null ? $q->orWhereNotNull($column) : $q->orWhere($column, $value);
        }
        foreach ($this->schema->plan($table) as $column => [$kind, $target]) {
            if ($kind === 'ref' && $this->schema->belongs($table, $column) && ($ids = $this->out[$target] ?? []) !== []) {
                $conditions[] = fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->whereNotNull($column)->whereIn($column, array_keys($ids)));
            }
            if ($kind === 'morph' && $this->schema->belongs($table, $column)) {
                foreach ($this->types($table, $target) as $type => $named) {
                    if ($named !== null && ($ids = $this->out[$named] ?? []) !== []) {
                        $conditions[] = fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->where($target, $type)->whereIn($column, array_keys($ids)));
                    }
                }
            }
        }

        return $conditions === [] ? null : function (Builder $q) use ($conditions) {
            foreach ($conditions as $condition) {
                $condition($q);
            }
        };
    }

    /** @return array<string, ?string> the table each type in the column names, null for one that names none */
    private function types(string $table, string $typeColumn): array
    {
        return $this->types[$table][$typeColumn] ??= ($this->rows)($table)->whereNotNull($typeColumn)->distinct()->pluck($typeColumn)
            ->mapWithKeys(fn (string $type) => [$type => self::tableOf($type)])->all();
    }

    /** The table a polymorphic type names, or null when it names no model. */
    public static function tableOf(?string $type): ?string
    {
        $class = $type ? (Relation::getMorphedModel($type) ?? $type) : null;

        return $class && class_exists($class) ? (new $class)->getTable() : null;
    }
}
