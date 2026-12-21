<?php

namespace App\Livewire\Services;

use App\Filament\Action;
use App\Models\Service;
use App\Models\User;
use App\Services\Checks\CheckService;
use App\Services\ServiceForm;
use App\Services\Services;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** One service: where it was bought, what it costs, when it expires, renewing it, and the changes that touched it. */
#[Layout('layouts::tenant')]
class ServiceShow extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Service $service;

    private function canManage(): bool
    {
        return auth()->user()->can('services.manage');
    }

    public function renewAction(): Action
    {
        return Action::make('renew')->label('Record renewal')
            ->visible(fn () => $this->canManage() && $this->service->status === 'active')
            ->modalDescription('The old expiry stays in the activity log.')
            ->schema([DatePicker::make('expires_on')->label('Now expires')->required()->after('today')])
            ->fillForm(fn () => ['expires_on' => $this->service->nextExpiry()?->toDateString()])
            ->modalSubmitActionLabel('Save renewal')
            ->action(function (array $data) {
                app(Services::class)->renew(auth()->user(), $this->service, $data['expires_on']);
                Notification::make()->title('Renewed until '.$this->service->expires_on->toFormattedDateString())->success()->send();
            });
    }

    public function checkNowAction(): Action
    {
        return Action::make('checkNow')->label('Check now')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage() && CheckService::checks($this->service))
            ->action(function (CheckService $check) {
                $check($this->service);
                Notification::make()->title($this->service->check_problem ? 'Checked, with a problem' : 'Checked')->body($this->service->check_problem)
                    ->{$this->service->check_problem ? 'warning' : 'success'}()->send();
            });
    }

    public function useFoundDateAction(): Action
    {
        return Action::make('useFoundDate')->label('Use this date')->size('sm')
            ->visible(fn () => $this->canManage() && $this->service->disagrees())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Change the expiry to '.$this->service->found_expires_on?->toFormattedDateString().'?')
            ->modalDescription('The old date stays in the activity log.')
            ->modalSubmitActionLabel('Use this date')
            ->action(fn () => app(Services::class)->useFoundDate(auth()->user(), $this->service));
    }

    public function remindMeAction(): Action
    {
        return Action::make('remindMe')->color('gray')->size('sm')
            ->label(fn () => $this->service->subscribers->contains(auth()->user()) ? 'Stop reminding me' : 'Remind me')
            ->action(fn () => app(Services::class)->remindMe(auth()->user(), $this->service, ! $this->service->subscribers->contains(auth()->user())));
    }

    public function chooseSubscribersAction(): Action
    {
        return Action::make('chooseSubscribers')->label('Choose people')->color('gray')->size('sm')
            ->visible(fn () => $this->canManage())
            ->schema([Select::make('users')->label('Reminded')->multiple()->searchable()
                ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->get()->filter->can('services.view')->pluck('name', 'public_id'))
                ->publicIds(User::class)])
            ->fillForm(fn () => ['users' => $this->service->subscribers->modelKeys()])
            ->action(function (array $data) {
                app(Services::class)->subscribers(auth()->user(), $this->service, $data['users'] ?? []);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function editAction(): Action
    {
        return Action::make('edit')->label('Edit')->color('gray')->modalWidth('3xl')
            ->visible(fn () => $this->canManage())
            ->schema(ServiceForm::fields($this->service))
            ->fillForm(fn () => [...$this->service->only(['name', 'kind', 'dns_host', 'hostnames', 'internal', 'vendor_id', 'account_number', 'provider_id',
                'reference', 'portal_url', 'cost', 'term', 'quantity', 'auto_renew', 'status', 'notes']),
                'purchased_on' => $this->service->purchased_on?->toDateString(), 'expires_on' => $this->service->expires_on?->toDateString(),
                ...(Services::seesDocs(auth()->user()) ? ['doc_page_ids' => $this->service->relatedDocs()->pluck('doc_pages.id')->all()] : [])])
            ->action(function (array $data) {
                app(Services::class)->save(auth()->user(), $this->service, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->color('danger')->outlined()
            ->visible(fn () => $this->canManage())
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Delete '.$this->service->name.'?')
            ->modalDescription('For a record made by mistake. One that ended is better kept as canceled. The activity log keeps its history.')
            ->modalSubmitActionLabel('Delete')
            ->action(function () {
                app(Services::class)->delete(auth()->user(), $this->service);
                Notification::make()->title('Service deleted')->success()->send();
                $this->redirectRoute('services.index');
            });
    }

    public function render(): View
    {
        $this->service->loadMissing(['vendor', 'subscribers']);

        return view('livewire.services.show', [
            'relatedDocs' => Services::seesDocs(auth()->user()) ? $this->service->relatedDocs()->get() : collect(),
            'remindersOn' => (bool) (app(Tenancy::class)->tenant()->settings['service_reminders'] ?? false),
            'reminderDays' => app(Tenancy::class)->tenant()->settings['service_reminder_days'] ?? Service::DEFAULT_REMINDER_DAYS,
        ])->title($this->service->name);
    }
}
