<?php

namespace App\Livewire\Checklists;

use App\Checklists\Checklists;
use App\Filament\Action;
use App\Labels\StatusTag;
use App\Models\Asset;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\User;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One checklist: its steps to tick, who ticked each and when, and steps added as it goes. */
#[Layout('layouts::tenant')]
class ChecklistShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Checklist $checklist;

    private function canWork(): bool
    {
        return auth()->user()->can('checklists.manage') && $this->checklist->cancelled_at === null;
    }

    private function item(string $publicId): ChecklistItem
    {
        return $this->checklist->items()->where('public_id', $publicId)->firstOrFail();
    }

    public function toggle(string $item): void
    {
        abort_unless($this->canWork(), 403);
        $step = $this->item($item);

        // The wipe step asks how before it is ticked; unticking it takes the wipe back off equipment not yet disposed.
        if ($step->does === 'wipe' && $this->equipment() && ! $step->done_at) {
            $this->mountAction('recordWipe', ['item' => $step->public_id]);

            return;
        }

        app(Checklists::class)->tick(auth()->user(), $this->checklist, $step, ! $step->done_at);
    }

    /** The equipment this checklist is for, when it is for equipment. */
    private function equipment(): ?Asset
    {
        return $this->checklist->subject instanceof Asset ? $this->checklist->subject : null;
    }

    /** Ticking the wipe step: when, how, and who (the person ticking it) go on the equipment, ready for disposal. */
    public function recordWipeAction(): Action
    {
        return Action::make('recordWipe')->label('Record the drive wipe')
            ->modalDescription('Goes on the equipment, and on its disposal record when it is disposed.')
            ->schema([
                DatePicker::make('wiped_on')->label('Wiped or destroyed on')->required()->maxDate(now())->default(now()->toDateString()),
                TextInput::make('method')->label('How')->required()->maxLength(255)->placeholder('NIST 800-88 purge, Secure Erase, drive shredded')
                    ->datalist(['NIST 800-88 clear', 'NIST 800-88 purge', 'Manufacturer secure erase', 'Cryptographic erase (BitLocker key destroyed)', 'Drive removed and shredded']),
            ])
            ->modalSubmitActionLabel('Record and tick')
            ->action(function (array $data, array $arguments) {
                abort_unless($this->canWork() && $this->equipment(), 403);
                $asset = app(Checklists::class)->recordWipe(auth()->user(), $this->checklist, $this->item($arguments['item'] ?? ''), $data['wiped_on'], $data['method']);
                Notification::make()->title('Drive wipe recorded on '.$asset->displayName())->success()
                    ->actions([Action::make('tag')->label('Print the Wiped tag')->button()
                        ->url(route('assets.status-tag', ['asset' => $asset, 'kind' => 'wiped']), shouldOpenInNewTab: true)])
                    ->send();
            });
    }

    public function addStepAction(): Action
    {
        return Action::make('addStep')->label('Add step')->color('gray')->size('sm')
            ->visible(fn () => $this->canWork())
            ->modalDescription('Only on this checklist. Change the template to add it to every new one.')
            ->schema([
                TextInput::make('title')->label('Step')->required()->maxLength(255),
                Textarea::make('details')->label('How, or where')->rows(2)->maxLength(2000),
            ])
            ->action(function (array $data) {
                app(Checklists::class)->addStep(auth()->user(), $this->checklist, $data['title'], $data['details'] ?? null);
            });
    }

    public function deleteStepAction(): Action
    {
        return Action::make('deleteStep')->label('Remove step')->iconButton()->icon('heroicon-o-x-mark')->color('gray')->size('sm')->tooltip('Remove step')
            ->visible(fn () => $this->canWork())
            ->requiresConfirmation()->modalHeading('Remove this step?')->modalDescription('Only from this checklist.')
            ->action(function (array $arguments) {
                app(Checklists::class)->removeStep(auth()->user(), $this->checklist, $this->item((string) ($arguments['item'] ?? '')));
            });
    }

    /** For equipment: the status tag its state calls for now, from this checklist. */
    public function printStatusTagAction(): Action
    {
        return StatusTag::oneAction(fn () => $this->equipment())
            ->visible(fn () => $this->equipment() !== null && ! $this->equipment()->isDisposed() && auth()->user()->can('assign', $this->equipment()));
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')
            ->visible(fn () => $this->canWork())
            ->schema([
                TextInput::make('name')->required()->maxLength(255),
                DatePicker::make('due_on')->label('Due'),
                Select::make('assigned_to_user_id')->label('For')->placeholder('Anyone')
                    ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('checklists.manage')->pluck('name', 'public_id'))
                    ->publicIds(User::class),
            ])
            ->fillForm(fn () => $this->checklist->only(['name', 'due_on', 'assigned_to_user_id']))
            ->action(function (array $data) {
                app(Checklists::class)->save(auth()->user(), $this->checklist, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function cancelAction(): Action
    {
        return Action::make('cancel')->label('Cancel checklist')->color('danger')->outlined()
            ->visible(fn () => $this->canWork() && $this->checklist->completed_at === null)
            ->requiresConfirmation()->modalHeading('Cancel this checklist?')
            ->modalDescription('For one started by mistake or no longer needed. It is kept, and can be reopened.')
            ->modalSubmitActionLabel('Cancel checklist')
            ->action(fn () => app(Checklists::class)->cancel(auth()->user(), $this->checklist));
    }

    public function reopenAction(): Action
    {
        return Action::make('reopen')->label('Reopen')->color('gray')
            ->visible(fn () => auth()->user()->can('checklists.manage') && $this->checklist->cancelled_at !== null)
            ->action(fn () => app(Checklists::class)->reopen(auth()->user(), $this->checklist));
    }

    public function render(): View
    {
        $this->checklist->loadMissing(['items.doneBy', 'items.asset', 'subject', 'assignee', 'starter', 'startedByToken', 'template']);

        return view('livewire.checklists.show', ['canWork' => $this->canWork()])->title($this->checklist->name);
    }
}
