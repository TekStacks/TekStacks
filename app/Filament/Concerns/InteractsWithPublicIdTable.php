<?php

namespace App\Filament\Concerns;

use App\Filament\SortableColumnFilters;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Filament's table, with every record key the browser sees being the record's public_id: row keys, bulk selections,
 * select all and reordering. Keys are translated at the edge, so Filament keeps working on integer keys inside. Models
 * without a public_id pass through untouched. The sort and filters a person picks are kept for their session, and every
 * visible sortable column gets a filter (SortableColumnFilters).
 */
trait InteractsWithPublicIdTable
{
    use InteractsWithTable {
        getTableRecordKey as protected getTableRecordIntegerKey;
        resolveTableRecord as protected resolveTableRecordByIntegerKey;
        getSelectedTableRecordsQuery as protected getSelectedTableRecordsQueryByIntegerKeys;
        getAllSelectableTableRecordKeys as protected getAllSelectableTableRecordIntegerKeys;
        getGroupedSelectableTableRecordKeys as protected getGroupedSelectableTableRecordIntegerKeys;
        reorderTable as protected reorderTableByIntegerKeys;
        makeTable as protected makeTableWithoutRememberedSort;
        getTable as protected getTableWithoutColumnFilters;
    }

    /** The table the column filters were added to, so they are added once per request. */
    private ?Table $tableWithColumnFilters = null;

    /** Every table keeps the sort and the filters a person picked for the rest of their session. */
    protected function makeTable(): Table
    {
        return $this->makeTableWithoutRememberedSort()->persistSortInSession()->persistFiltersInSession();
    }

    /**
     * The table as the component configured it, plus a filter for each sortable column it shows. Added on first use,
     * after the component's table() has run, so its columns and its own filters are known.
     */
    #[Unexposed]
    public function getTable(): Table
    {
        $table = $this->getTableWithoutColumnFilters();

        if ($this->tableWithColumnFilters !== $table) {
            $this->tableWithColumnFilters = $table;
            $table->pushFilters(SortableColumnFilters::for($table));
        }

        return $table;
    }

    /**
     * A link may open a table already searched: ?tableSearch=... (the equipment page's device library entry, a
     * renewal's Vault secret, a search result's link). Read once, on the first load, before Filament draws the table.
     */
    public function mountInteractsWithPublicIdTable(): void
    {
        $search = request()->query('tableSearch');
        if (is_string($search) && trim($search) !== '' && blank($this->tableSearch)) {
            $this->tableSearch = mb_substr(trim($search), 0, 100);
        }
    }

    public function getTableRecordKey(Model|array $record): string
    {
        return $record instanceof Model && $this->tableUsesPublicIds()
            ? (string) $record->getRouteKey()
            : $this->getTableRecordIntegerKey($record);
    }

    protected function resolveTableRecord(?string $key): Model|array|null
    {
        if ($key === null || ! $this->tableUsesPublicIds()) {
            return $this->resolveTableRecordByIntegerKey($key);
        }

        $integer = $this->tableIntegerKeys([$key])[$key] ?? null;

        return $integer === null ? null : $this->resolveTableRecordByIntegerKey((string) $integer);
    }

    public function getSelectedTableRecordsQuery(bool $shouldFetchSelectedRecords = true, ?int $chunkSize = null): Builder
    {
        if (! $this->tableUsesPublicIds()) {
            return $this->getSelectedTableRecordsQueryByIntegerKeys($shouldFetchSelectedRecords, $chunkSize);
        }

        [$selected, $deselected] = [$this->selectedTableRecords, $this->deselectedTableRecords];
        $this->selectedTableRecords = array_values($this->tableIntegerKeys($selected));
        $this->deselectedTableRecords = array_values($this->tableIntegerKeys($deselected));

        try {
            return $this->getSelectedTableRecordsQueryByIntegerKeys($shouldFetchSelectedRecords, $chunkSize);
        } finally {
            [$this->selectedTableRecords, $this->deselectedTableRecords] = [$selected, $deselected];
        }
    }

    public function getAllSelectableTableRecordKeys(): array
    {
        return $this->tablePublicKeys($this->getAllSelectableTableRecordIntegerKeys());
    }

    public function getGroupedSelectableTableRecordKeys(?string $group): array
    {
        return $this->tablePublicKeys($this->getGroupedSelectableTableRecordIntegerKeys($group));
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if ($this->tableUsesPublicIds()) {
            $integers = $this->tableIntegerKeys($order);
            $order = array_values(array_filter(array_map(fn ($key) => $integers[$key] ?? null, $order)));
            $draggedRecordKey = $draggedRecordKey === null ? null : ($integers[$draggedRecordKey] ?? null);
        }

        $this->reorderTableByIntegerKeys($order, $draggedRecordKey);
    }

    private function tableUsesPublicIds(): bool
    {
        $model = $this->tableModelInstance();

        return $model !== null && $model->getRouteKeyName() !== $model->getKeyName();
    }

    private function tableModelInstance(): ?Model
    {
        $class = $this->getTable()->getModel();

        return $class ? new $class : null;
    }

    /**
     * public_id => integer key, for the ids given. Scopes are lifted here only to translate; the
     * table's own query still decides which records may be touched.
     *
     * @param  array<int|string>  $publicIds
     * @return array<string, int|string>
     */
    private function tableIntegerKeys(array $publicIds): array
    {
        if ($publicIds === []) {
            return [];
        }

        $model = $this->tableModelInstance();

        return $model->newQueryWithoutScopes()
            ->whereIn($model->getRouteKeyName(), array_map('strval', $publicIds))
            ->pluck($model->getKeyName(), $model->getRouteKeyName())
            ->all();
    }

    /**
     * @param  array<int|string>  $integerKeys
     * @return array<string>
     */
    private function tablePublicKeys(array $integerKeys): array
    {
        if ($integerKeys === [] || ! $this->tableUsesPublicIds()) {
            return $integerKeys;
        }

        $model = $this->tableModelInstance();
        $map = $model->newQueryWithoutScopes()
            ->whereKey($integerKeys)
            ->pluck($model->getRouteKeyName(), $model->getKeyName());

        return array_values(array_filter(array_map(fn ($key) => $map[$key] ?? null, $integerKeys)));
    }
}
