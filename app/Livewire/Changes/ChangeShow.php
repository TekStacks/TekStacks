<?php

namespace App\Livewire\Changes;

use App\Changes\SaveChange;
use App\Filament\Action;
use App\Models\Change;
use App\Models\DeviceConfig;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One change: why, who, when, what it touched, how to undo it, and moving it along. */
#[Layout('layouts::tenant')]
class ChangeShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Change $change;

    private function statusAction(string $name, string $status, string $label, string $heading, string $description, string $color = 'gray', array $from = ['planned']): Action
    {
        return Action::make($name)->label($label)->color($color)->outlined($color === 'danger')
            ->visible(fn () => auth()->user()->can('changes.manage') && in_array($this->change->status, $from, true))
            ->requiresConfirmation()->modalHeading($heading)->modalDescription($description)->modalSubmitActionLabel($label)
            ->action(function (SaveChange $save) use ($status, $label) {
                try {
                    $save->setStatus(auth()->user(), $this->change, $status, auth()->user());
                } catch (ValidationException $e) {
                    Notification::make()->title('Not yet')->body(collect($e->errors())->flatten()->first())->warning()->send();

                    return;
                } catch (Conflict $e) {
                    Notification::make()->title('Not now')->body($e->getMessage())->warning()->send();
                    $this->change->refresh();

                    return;
                }
                Notification::make()->title($label.': done')->success()->send();
            });
    }

    public function markDoneAction(): Action
    {
        return $this->statusAction('markDone', 'done', 'Mark done', 'Mark this change done?', 'It is recorded as done now, by you, unless a time and person were already set.', 'primary');
    }

    public function rollBackAction(): Action
    {
        return $this->statusAction('rollBack', 'rolled_back', 'Roll back', 'Record that this change was rolled back?', 'Undo it in the systems it touched first; this records that it was undone.', 'danger', ['done']);
    }

    public function cancelAction(): Action
    {
        return $this->statusAction('cancel', 'cancelled', 'Cancel', 'Cancel this change?', 'It stays in the log as canceled. Changes are never deleted.', 'danger');
    }

    public function approveAction(): Action
    {
        return Action::make('approve')->label('Approve')
            ->visible(fn () => auth()->user()->can('changes.approve') && $this->change->status === 'planned' && $this->change->approved_at === null)
            ->requiresConfirmation()->modalHeading('Approve this change?')->modalDescription('Your name and the time are recorded with it.')->modalSubmitActionLabel('Approve')
            ->action(function (SaveChange $save) {
                $save->approve(auth()->user(), $this->change, auth()->user());
                Notification::make()->title('Approved')->success()->send();
            });
    }

    public function render(): View
    {
        $this->change->load(['targets.subject', 'files.file', 'requestedByEmployee', 'requestedByUser', 'doneBy', 'approvedBy']);

        // Config copies saved for this change, for people who may see them.
        $configCopies = Vault::on(app(Tenancy::class)->tenant()) && auth()->user()->can('secrets.view')
            ? DeviceConfig::withoutGlobalScope(OrganizationScope::class)->where('change_id', $this->change->getKey())->with('asset')->orderBy('id')->get()
            : collect();

        return view('livewire.changes.show', ['configCopies' => $configCopies])->title($this->change->title);
    }
}
