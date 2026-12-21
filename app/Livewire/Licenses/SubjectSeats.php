<?php

namespace App\Livewire\Licenses;

use App\Filament\Action;
use App\Licenses\Seats;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\VirtualMachine;
use App\Tenancy\OrganizationScope;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/** The license seats an employee, a piece of equipment or a virtual machine holds, on its page, and giving one more. */
class SubjectSeats extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Model $subject;

    private function column(): string
    {
        return Seats::column($this->subject);
    }

    public function giveSeatAction(): Action
    {
        return Action::make('giveSeat')->label('Give a seat')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('licenses.manage') && ! ($this->subject instanceof Employee && ! $this->subject->account_enabled)
                && ! ($this->subject instanceof Asset && $this->subject->isDisposed()) && ! ($this->subject instanceof VirtualMachine && $this->subject->isDecommissioned()))
            ->schema([
                Select::make('license')->label('License')->required()->searchable()
                    ->options(fn () => License::withoutGlobalScope(OrganizationScope::class)->with('software')->where('organization_id', $this->subject->organization_id)
                        ->where('status', 'active')->where('kind', $this->subject instanceof Employee ? '!=' : '=', 'device')
                        ->whereDoesntHave('assignments', fn ($q) => $q->where($this->column(), $this->subject->getKey()))
                        ->withCount('assignments')->get()->sortBy(fn (License $l) => $l->label())
                        ->mapWithKeys(fn (License $l) => [$l->public_id => $l->label().' ('.$l->seatLine().' used)'])),
                TextInput::make('note')->maxLength(255),
            ])
            ->action(function (array $data) {
                $license = License::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->subject->organization_id)
                    ->where('public_id', $data['license'])->firstOrFail();
                try {
                    app(Seats::class)->give(auth()->user(), $license, $this->subject, $data['note'] ?? null);
                } catch (Conflict $e) {
                    Notification::make()->title(rtrim($e->getMessage(), '.'))->warning()->send();

                    return;
                }
                Notification::make()->title('Seat given')->body($license->isOverAllocated() ? 'This license now has more seats given out than it owns.' : null)
                    ->{$license->isOverAllocated() ? 'warning' : 'success'}()->send();
            });
    }

    public function takeBackAction(): Action
    {
        return Action::make('takeBack')->label('Take back')->iconButton()->icon('heroicon-o-x-mark')->tooltip('Take back')->color('gray')->size('sm')
            ->visible(fn () => auth()->user()->can('licenses.manage'))
            ->requiresConfirmation()->modalHeading('Take this seat back?')
            ->action(fn (array $arguments) => app(Seats::class)->takeBack(auth()->user(), LicenseSeat::where($this->column(), $this->subject->getKey())->where('public_id', (string) ($arguments['seat'] ?? ''))->firstOrFail()));
    }

    public function render(): View
    {
        return view('livewire.licenses.subject', [
            'seats' => LicenseSeat::where($this->column(), $this->subject->getKey())
                ->with(['license' => fn ($q) => $q->withoutGlobalScope(OrganizationScope::class), 'license.software' => fn ($q) => $q->withoutGlobalScope(OrganizationScope::class)])
                ->get()->sortBy(fn (LicenseSeat $s) => $s->license?->label()),
        ]);
    }
}
