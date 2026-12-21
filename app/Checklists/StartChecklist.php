<?php

namespace App\Checklists;

use App\Filament\Action;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * The Start checklist action and form, shared by employee and equipment pages. Offers the active templates for that
 * kind of record and its client.
 */
final class StartChecklist
{
    public static function appliesTo(Model $subject): string
    {
        return $subject instanceof Employee ? 'employee' : 'asset';
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    public static function fields(string $appliesTo, int $organizationId): array
    {
        return [
            Select::make('template_id')->label('Checklist')->required()->selectablePlaceholder(false)
                ->options(fn () => ChecklistTemplate::offeredFor($appliesTo, $organizationId)->pluck('name', 'public_id'))
                ->default(fn () => ChecklistTemplate::offeredFor($appliesTo, $organizationId)->value('public_id'))
                ->publicIds(ChecklistTemplate::class),
            DatePicker::make('due_on')->label('Due'),
            Select::make('assigned_to_user_id')->label('For')->placeholder('Anyone')
                ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('checklists.manage')->pluck('name', 'public_id'))
                ->publicIds(User::class),
        ];
    }

    /** Starts it for $subject and opens the new checklist. */
    public static function action(callable $subject): Action
    {
        return Action::make('startChecklist')->label('Start checklist')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('checklists.manage'))
            ->modalDescription('Its steps are copied from the template, so you can add to this one without changing the template.')
            ->schema(fn () => self::fields(self::appliesTo($subject()), $subject()->organization_id))
            ->modalSubmitActionLabel('Start')
            ->action(function (array $data, Component $livewire) use ($subject) {
                $record = $subject();
                $template = ChecklistTemplate::offeredFor(self::appliesTo($record), $record->organization_id)->findOrFail($data['template_id']);
                $checklist = app(Checklists::class)->start(auth()->user(), $template, $record, $data['due_on'] ?? null, $data['assigned_to_user_id'] ?? null);
                $livewire->redirectRoute('checklists.show', $checklist);
            });
    }
}
