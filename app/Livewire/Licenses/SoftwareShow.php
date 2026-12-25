<?php

namespace App\Livewire\Licenses;

use App\Filament\Action;
use App\Licenses\LicenseForm;
use App\Licenses\Licenses;
use App\Licenses\Seats;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Software;
use App\Models\User;
use App\Models\VirtualMachine;
use App\Renewals\ReminderList;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One product: its licenses, their seats, and keys revealed on request. */
#[Layout('layouts::tenant')]
class SoftwareShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Software $software;

    /** Licenses whose key is shown, by public id. Revealing is audited, so only reveal() adds to it. */
    #[Locked]
    public array $revealed = [];

    private function canManage(): bool
    {
        return auth()->user()->can('licenses.manage');
    }

    private function license(array $arguments): License
    {
        return $this->software->licenses()->where('public_id', (string) ($arguments['license'] ?? ''))->firstOrFail();
    }

    public function reveal(string $license): void
    {
        abort_unless($this->canManage(), 403);
        $found = $this->license(['license' => $license]);
        if (! in_array($license, $this->revealed, true)) {
            app(Licenses::class)->revealKey(auth()->user(), $found);
            $this->revealed[] = $license;
        }
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')
            ->visible(fn () => $this->canManage())
            ->schema(LicenseForm::software())
            ->fillForm(fn () => $this->software->only(['name', 'publisher', 'category', 'notes']))
            ->action(fn (array $data) => app(Licenses::class)->saveSoftware(auth()->user(), $this->software, $data));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete '.$this->software->name.'?')
            ->modalDescription('Its licenses and seats go with it. The activity log keeps their history.')
            ->action(function () {
                app(Licenses::class)->deleteSoftware(auth()->user(), $this->software);
                Notification::make()->title('Software deleted')->success()->send();
                $this->redirectRoute('software.index');
            });
    }

    public function addLicenseAction(): Action
    {
        return Action::make('addLicense')->label('Add license')->modalWidth('3xl')
            ->visible(fn () => $this->canManage())
            ->schema(LicenseForm::license())
            ->action(function (array $data) {
                app(Licenses::class)->add(auth()->user(), $this->software, $data);
                Notification::make()->title('License added')->success()->send();
            });
    }

    public function editLicenseAction(): Action
    {
        return Action::make('editLicense')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->tooltip('Edit')->color('gray')->modalWidth('3xl')
            ->visible(fn () => $this->canManage())
            ->schema(LicenseForm::license(editing: true))
            ->fillForm(fn (array $arguments) => [...($license = $this->license($arguments))->only(['name', 'kind', 'seats', 'vendor_id', 'order_number', 'term', 'auto_renew', 'cost', 'status', 'notes']),
                'purchased_on' => $license->purchased_on?->toDateString(), 'expires_on' => $license->expires_on?->toDateString()])
            ->action(function (array $data, array $arguments) {
                app(Licenses::class)->save(auth()->user(), $this->license($arguments), $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function remindMeAction(): Action
    {
        return Action::make('remindMe')->color('gray')->size('sm')->link()
            ->hidden(fn (array $arguments) => $this->license($arguments)->reminders_off || ReminderList::for($this->software->organization)->includes(auth()->user()))
            ->label(fn (array $arguments) => $this->license($arguments)->subscribers()->whereKey(auth()->id())->exists() ? 'Stop reminding me' : 'Remind me')
            ->action(fn (array $arguments) => app(Licenses::class)->remindMe(auth()->user(), $license = $this->license($arguments), ! $license->subscribers()->whereKey(auth()->id())->exists()));
    }

    public function chooseSubscribersAction(): Action
    {
        return Action::make('chooseSubscribers')->label('Choose people')->color('gray')->size('sm')->link()
            ->visible(fn (array $arguments) => $this->canManage() && ! $this->license($arguments)->reminders_off)
            ->schema([Select::make('users')->label('Reminded')->multiple()->searchable()
                ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('licenses.view')->pluck('name', 'public_id'))
                ->publicIds(User::class)])
            ->fillForm(fn (array $arguments) => ['users' => $this->license($arguments)->subscribers->filter->isActive()->modelKeys()])
            ->action(function (array $data, array $arguments) {
                app(Licenses::class)->subscribers(auth()->user(), $this->license($arguments), $data['users'] ?? []);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function remindersAction(): Action
    {
        return Action::make('reminders')->color('gray')->size('sm')->link()
            ->visible(fn () => $this->canManage())
            ->label(fn (array $arguments) => $this->license($arguments)->reminders_off ? 'Turn reminders on' : 'Turn reminders off')
            ->requiresConfirmation(fn (array $arguments) => ! $this->license($arguments)->reminders_off)
            ->modalHeading('Turn reminders off for this license?')
            ->modalDescription(fn () => 'Nobody is reminded of it, not even '.ReminderList::for($this->software->organization)->whose().' list. Turning them back on reminds the same people again.')
            ->modalSubmitActionLabel('Turn reminders off')
            ->action(function (array $arguments) {
                $license = $this->license($arguments);
                app(Licenses::class)->reminders(auth()->user(), $license, $license->reminders_off);
                Notification::make()->title($license->reminders_off ? 'Reminders off' : 'Reminders on')->success()->send();
            });
    }

    public function deleteLicenseAction(): Action
    {
        return Action::make('deleteLicense')->label('Delete')->iconButton()->icon('heroicon-o-trash')->tooltip('Delete')->color('gray')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Delete this license?')
            ->modalDescription('For one recorded by mistake; one that ended is better kept as canceled. Its seats go with it.')
            ->action(fn (array $arguments) => app(Licenses::class)->delete(auth()->user(), $this->license($arguments)));
    }

    public function assignSeatAction(): Action
    {
        return Action::make('assignSeat')->label('Give a seat')->size('sm')->color('gray')
            ->visible(fn () => $this->canManage())
            ->schema(fn (array $arguments) => [
                Select::make('holder')->required()->searchable()
                    ->label($this->license($arguments)->seatsFor() === 'asset' ? 'Equipment or virtual machine' : 'Employee')
                    ->getSearchResultsUsing(fn (string $search) => $this->holderOptions($this->license($arguments), $search))
                    ->getOptionLabelUsing(function ($value) use ($arguments) {
                        $holder = rescue(fn () => $this->holder($this->license($arguments), (string) $value), null, false);

                        return $holder instanceof Asset ? $holder->displayName() : ($holder instanceof VirtualMachine ? $holder->name.' (virtual machine)' : $holder?->name);
                    }),
                TextInput::make('note')->maxLength(255),
            ])
            ->action(function (array $data, array $arguments) {
                $license = $this->license($arguments);
                try {
                    app(Seats::class)->give(auth()->user(), $license, $this->holder($license, (string) $data['holder']), $data['note'] ?? null);
                } catch (Conflict $e) {
                    Notification::make()->title(rtrim($e->getMessage(), '.'))->warning()->send();

                    return;
                }
                Notification::make()->title('Seat given')->body($license->fresh()->isOverAllocated() ? 'This license now has more seats given out than it owns.' : null)
                    ->{$license->fresh()->isOverAllocated() ? 'warning' : 'success'}()->send();
            });
    }

    public function removeSeatAction(): Action
    {
        return Action::make('removeSeat')->label('Take back')->iconButton()->icon('heroicon-o-x-mark')->tooltip('Take back')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()->modalHeading('Take this seat back?')
            ->action(function (array $arguments) {
                app(Seats::class)->takeBack(auth()->user(), LicenseSeat::whereIn('license_id', $this->software->licenses()->select('id'))->where('public_id', (string) ($arguments['seat'] ?? ''))->firstOrFail());
            });
    }

    /** @return array<string, string> */
    private function holderOptions(License $license, string $search): array
    {
        $orgId = $this->software->organization_id;

        return $license->seatsFor() === 'asset'
            ? Asset::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $orgId)->active()->with('manufacturer')
                ->where(fn ($q) => $q->where('asset_tag', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('serial_number', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%"))
                ->orderBy('asset_tag')->limit(20)->get()->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->displayName()])
                ->union(VirtualMachine::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $orgId)->active()
                    ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('hostname', 'like', "%{$search}%"))
                    ->orderBy('name')->limit(20)->get()->mapWithKeys(fn (VirtualMachine $vm) => [$vm->public_id => $vm->name.' (virtual machine)']))->all()
            : Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $orgId)->current()
                ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                ->orderBy('name')->limit(20)->pluck('name', 'public_id')->all();
    }

    private function holder(License $license, string $publicId): Asset|Employee|VirtualMachine
    {
        $model = match (true) {
            $license->seatsFor() !== 'asset' => Employee::class,
            str_starts_with($publicId, VirtualMachine::PUBLIC_ID_PREFIX.'_') => VirtualMachine::class,
            default => Asset::class,
        };

        return $model::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $this->software->organization_id)->where('public_id', $publicId)->firstOrFail();
    }

    public function render(): View
    {
        $licenses = $this->software->licenses()->with(['vendor', 'subscribers', 'assignments.employee', 'assignments.asset.manufacturer', 'assignments.virtualMachine'])->withCount('assignments')
            ->orderByRaw("status = 'cancelled'")->orderBy('expires_on')->get();

        return view('livewire.licenses.show', ['licenses' => $licenses, 'canManage' => $this->canManage(), 'reminderList' => $list = ReminderList::for($this->software->organization),
            'listedMe' => $list->includes(auth()->user()), 'remindersOn' => (bool) (app(Tenancy::class)->tenant()->settings['service_reminders'] ?? false)])->title($this->software->name);
    }
}
