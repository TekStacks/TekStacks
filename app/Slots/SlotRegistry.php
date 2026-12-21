<?php

namespace App\Slots;

use App\Filament\Action;
use App\Models\Tenant;
use Closure;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What packages add to the core's pages: sections, table columns, row actions, modal fields and dashboard figures, by
 * slot. A package adds them from its service provider's boot(), beside its Livewire components:
 *
 *     $this->app->make(SlotRegistry::class)->section(Slot::CompanySecurity, new Section('widgets.section'));
 *
 * @api
 */
final class SlotRegistry
{
    /** @var array<string, list<Section>> */
    private array $sections = [];

    /** @var array<string, list<TableColumn>> */
    private array $columns = [];

    /** @var array<string, list<RowAction>> */
    private array $rowActions = [];

    /** @var array<string, list<FormField>> */
    private array $fields = [];

    /** @var array<string, list<Figure>> */
    private array $figures = [];

    public function section(Slot $slot, Section $section): static
    {
        $this->sections[$slot->name][] = $section;

        return $this;
    }

    public function column(Slot $slot, TableColumn $column): static
    {
        $this->columns[$slot->name][] = $column;

        return $this;
    }

    public function rowAction(Slot $slot, RowAction $action): static
    {
        $this->rowActions[$slot->name][] = $action;

        return $this;
    }

    public function field(Slot $slot, FormField $field): static
    {
        $this->fields[$slot->name][] = $field;

        return $this;
    }

    public function figure(Slot $slot, Figure $figure): static
    {
        $this->figures[$slot->name][] = $figure;

        return $this;
    }

    /**
     * The figures in a slot this person sees that the company has, as a dashboard card's numbers: each a label and a
     * value worked out when the card is drawn.
     *
     * @return list<array{label: string, value: Closure(): (int|string)}>
     */
    public function figures(Slot $slot, Tenant $tenant, ?Authorizable $user): array
    {
        return array_values(array_map(
            fn (Figure $figure) => ['label' => $figure->label, 'value' => fn () => ($figure->value)($tenant)],
            array_filter($this->figures[$slot->name] ?? [], fn (Figure $figure) => $figure->visibleTo($user) && ($figure->when)($tenant)),
        ));
    }

    /** @return list<Component> */
    public function fields(Slot $slot, Model $record, ?Authorizable $user): array
    {
        return array_values(array_filter(array_map(
            fn (FormField $field) => $field->visibleTo($user) ? ($field->field)($record) : null,
            $this->fields[$slot->name] ?? [],
        )));
    }

    /**
     * The sections in these slots this person sees in this company, by position. A section that names a feature shows
     * only when the company is given and has it.
     *
     * @param  list<Slot>  $slots
     * @return Collection<int, Section>
     */
    public function sections(array $slots, ?Authorizable $user, ?Tenant $tenant = null): Collection
    {
        return collect($slots)
            ->flatMap(fn (Slot $slot) => $this->sections[$slot->name] ?? [])
            ->filter(fn (Section $section) => $section->visibleTo($user, $tenant))
            ->sortBy('position')
            ->values();
    }

    /** @return list<Column> */
    public function columns(Slot $slot, ?Authorizable $user): array
    {
        return array_map(fn (TableColumn $column) => ($column->column)(), $this->visibleColumns($slot, $user));
    }

    /** @return list<Action> */
    public function rowActions(Slot $slot, ?Authorizable $user): array
    {
        return array_map(fn (RowAction $action) => ($action->action)(), $this->visibleRowActions($slot, $user));
    }

    /** @return list<string> */
    public function explanations(Slot $slot, ?Authorizable $user): array
    {
        return array_values(array_filter(array_map(fn (TableColumn $column) => $column->explanation, $this->visibleColumns($slot, $user))));
    }

    /**
     * The relations the columns and row actions in a slot this person sees read, for the table's query. They are merged
     * as array_merge() merges: a plain relation name is kept from every part, but when two parts constrain one relation
     * (the same string key), the part added last wins and the other's constraint is dropped.
     *
     * @return array<int|string, mixed>
     */
    public function with(Slot $slot, ?Authorizable $user): array
    {
        return array_merge(
            ...array_map(fn (TableColumn|RowAction $part) => $part->with, [...$this->visibleColumns($slot, $user), ...$this->visibleRowActions($slot, $user)]),
        );
    }

    /** @return list<TableColumn> */
    private function visibleColumns(Slot $slot, ?Authorizable $user): array
    {
        return array_values(array_filter($this->columns[$slot->name] ?? [], fn (TableColumn $column) => $column->visibleTo($user)));
    }

    /** @return list<RowAction> */
    private function visibleRowActions(Slot $slot, ?Authorizable $user): array
    {
        return array_values(array_filter($this->rowActions[$slot->name] ?? [], fn (RowAction $action) => $action->visibleTo($user)));
    }
}
