<?php

namespace App\Filament;

use App\Tenancy\Tenancy;
use BackedEnum;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Support\Contracts\HasLabel;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A filter for each column a table shows that can be sorted: the values to pick for a column that links another
 * record or holds a fixed list (an enum, yes or no), a from and to range of days for a date. Free text gets none. A
 * column the table already filters itself, by its name, its relation, its key or its label, is left to the table's own
 * filter.
 */
class SortableColumnFilters
{
    /** How a picked day reads in an active filter, the same as a date in a table cell. */
    private const SHOWN = 'M j, Y';

    /** @return list<BaseFilter> */
    public static function for(Table $table): array
    {
        $class = $table->getModel();
        if ($class === null) {
            return [];
        }

        $model = new $class;
        $taken = self::taken($table);
        $filters = [];

        foreach ($table->getColumns() as $column) {
            if (! $column->isSortable()) {
                continue;
            }

            $filter = self::filter($model, $column);
            if ($filter === null || self::isTaken($taken, $filter->getName(), $column)) {
                continue;
            }

            $filters[] = $filter->visible(fn () => ! $column->isHidden());
        }

        return $filters;
    }

    private static function filter(Model $model, Column $column): ?BaseFilter
    {
        $name = $column->getName();

        if (substr_count($name, '.') === 1) {
            return self::relationFilter($model, $column, ...explode('.', $name));
        }

        $cast = $model->getCasts()[$name] ?? null;
        if (is_string($cast) && enum_exists($cast) && is_subclass_of($cast, BackedEnum::class)) {
            return self::enumFilter($column, $cast);
        }
        if ($cast === 'boolean' || $cast === 'bool') {
            return TernaryFilter::make($name)->label($column->getLabel());
        }

        return match (self::dateKind($model, $column)) {
            'date' => self::dateFilter($column, inCompanyZone: false),
            'datetime' => self::dateFilter($column, inCompanyZone: true),
            default => null,
        };
    }

    /**
     * Each case of the enum a column holds, by its stored value.
     *
     * @param  class-string<BackedEnum>  $enum
     */
    private static function enumFilter(Column $column, string $enum): SelectFilter
    {
        $options = [];
        foreach ($enum::cases() as $case) {
            $options[$case->value] = match (true) {
                $case instanceof HasLabel => (string) $case->getLabel(),
                method_exists($case, 'label') => (string) $case->label(),
                default => Str::headline($case->name),
            };
        }

        return SelectFilter::make($column->getName())->label($column->getLabel())->options($options);
    }

    /** 'date' for a stored day, 'datetime' for a stored moment, null for anything else. */
    private static function dateKind(Model $model, Column $column): ?string
    {
        $name = $column->getName();
        $cast = $model->getCasts()[$name] ?? null;

        return match (true) {
            is_string($cast) && Str::startsWith($cast, ['date', 'immutable_date']) && ! Str::contains($cast, 'time') => 'date',
            is_string($cast) && Str::startsWith($cast, ['datetime', 'immutable_datetime']) => 'datetime',
            in_array($name, $model->getDates(), true) => 'datetime',
            $cast === null && $column instanceof TextColumn && $column->isDateTime() => 'datetime',
            $cast === null && $column instanceof TextColumn && $column->isDate() => 'date',
            default => null,
        };
    }

    /**
     * From and to, both days and both included. A stored moment is compared from the start of the first day to the
     * end of the last in the company's time zone, or in UTC with no company; a stored day is compared as it is.
     */
    private static function dateFilter(Column $column, bool $inCompanyZone): Filter
    {
        $name = $column->getName();
        $label = (string) $column->getLabel();
        $zone = function () use ($inCompanyZone): string {
            $tenancy = app(Tenancy::class);

            return $inCompanyZone && $tenancy->initialized() ? ($tenancy->tenant()->timezone ?: 'UTC') : 'UTC';
        };

        return Filter::make($name)->label($label)
            ->schema([
                DayPicker::make('from')->label($label.' from'),
                DayPicker::make('until')->label($label.' to'),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when(self::day($data['from'] ?? null, $zone), fn (Builder $q, Carbon $day) => $inCompanyZone
                    ? $q->where($q->qualifyColumn($name), '>=', $day->utc())
                    : $q->whereDate($q->qualifyColumn($name), '>=', $day->toDateString()))
                ->when(self::day($data['until'] ?? null, $zone), fn (Builder $q, Carbon $day) => $inCompanyZone
                    ? $q->where($q->qualifyColumn($name), '<', $day->addDay()->utc())
                    : $q->whereDate($q->qualifyColumn($name), '<=', $day->toDateString())))
            ->indicateUsing(fn (array $data): array => array_values(array_filter([
                ($from = self::day($data['from'] ?? null, fn () => 'UTC')) ? "{$label} from {$from->format(self::SHOWN)}" : null,
                ($until = self::day($data['until'] ?? null, fn () => 'UTC')) ? "{$label} to {$until->format(self::SHOWN)}" : null,
            ])));
    }

    /**
     * The start of the day picked, in the zone given, or null for anything that is not a real Y-m-d day.
     *
     * @param  callable(): string  $zone  read only when a day is picked
     */
    private static function day(mixed $value, callable $zone): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = substr($value, 0, 10);
        try {
            $day = Carbon::createFromFormat('!Y-m-d', $value, $zone());
        } catch (InvalidFormatException) {
            return null;
        }

        return $day->format('Y-m-d') === $value ? $day : null;
    }

    /** Values to pick for a column showing one attribute of a record the row links to, keyed by public id. */
    private static function relationFilter(Model $model, Column $column, string $relation, string $attribute): ?SelectFilter
    {
        if (! method_exists($model, $relation)) {
            return null;
        }

        $link = $model->{$relation}();
        if (! $link instanceof BelongsTo) {
            return null;
        }

        $related = $link->getRelated();
        if ($related->getRouteKeyName() !== 'public_id') {
            return null;
        }

        $relatedClass = $related::class;
        $key = $link->getForeignKeyName();

        return SelectFilter::make($key)->label($column->getLabel())->searchable()
            ->options(fn () => $relatedClass::query()->orderBy($attribute)->pluck($attribute, 'public_id')->all())
            ->publicIds($relatedClass, $key);
    }

    /** @return list<string> the names and labels of the table's own filters, folded to compare */
    private static function taken(Table $table): array
    {
        $taken = [];
        foreach ($table->getFilters(withHidden: true) as $filter) {
            $taken[] = Str::snake($filter->getName());
            $taken[] = Str::snake((string) $filter->getLabel());
        }

        return array_values(array_filter($taken, filled(...)));
    }

    /** @param  list<string>  $taken */
    private static function isTaken(array $taken, string $filterName, Column $column): bool
    {
        $name = $column->getName();
        $candidates = [$filterName, $name, Str::before($name, '.'), (string) $column->getLabel()];

        return array_intersect(array_map(fn (string $c) => Str::snake($c), $candidates), $taken) !== [];
    }
}
