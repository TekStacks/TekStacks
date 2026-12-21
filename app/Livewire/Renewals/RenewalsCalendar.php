<?php

namespace App\Livewire\Renewals;

use App\Filament\Action;
use App\Licenses\Licenses;
use App\Models\License;
use App\Models\Service;
use App\Models\User;
use App\Renewals\CalendarFeed;
use App\Renewals\EquipmentReminders;
use App\Renewals\Renewals;
use App\Services\Services;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One calendar of everything with a date to act on. */
#[Layout('layouts::tenant')]
#[Title('Renewals')]
class RenewalsCalendar extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** How far ahead the panel beside the month looks, and the list view. */
    public const SOON_DAYS = 30;

    public const LIST_DAYS = 90;

    #[Url]
    public string $month = '';

    #[Url]
    public string $view = 'month';

    /** @var list<string> */
    #[Url]
    public array $kinds = [];

    /** The picker's month (1 to 12) and year, kept in step with the month on show. */
    public mixed $shownMonth = null;

    public mixed $shownYear = null;

    /** Shown once after the feed link is made or reset. */
    public ?string $feedUrl = null;

    public function mount(): void
    {
        $this->month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : now()->local()->format('Y-m');
        $this->view = in_array($this->view, ['month', 'list'], true) ? $this->view : 'month';
    }

    public function previous(): void
    {
        $this->month = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->subMonth()->format('Y-m');
    }

    public function next(): void
    {
        $this->month = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->addMonth()->format('Y-m');
    }

    public function today(): void
    {
        $this->month = now()->local()->format('Y-m');
    }

    /** Picks the month on show; anything but 1 to 12 is ignored. */
    public function updatedShownMonth(mixed $month): void
    {
        $month = (string) $month;
        if (preg_match('/^\d{1,2}$/', $month) && (int) $month >= 1 && (int) $month <= 12) {
            $this->month = substr($this->month, 0, 4).'-'.sprintf('%02d', (int) $month);
        }
    }

    /** Picks the year on show, same month; anything but a year the picker offers is ignored. */
    public function updatedShownYear(mixed $year): void
    {
        $year = (string) $year;
        if (preg_match('/^\d{4}$/', $year) && in_array((int) $year, $this->years(), true)) {
            $this->month = $year.substr($this->month, 4);
        }
    }

    /**
     * The years the picker offers: five back and ten ahead of this year, stretched to the year on show.
     *
     * @return list<int>
     */
    public function years(): array
    {
        $now = (int) now()->local()->format('Y');
        $shown = (int) substr($this->month, 0, 4);

        return range(min($now - 5, $shown), max($now + 10, $shown));
    }

    public function toggleKind(string $kind): void
    {
        $this->kinds = in_array($kind, $this->kinds, true) ? array_values(array_diff($this->kinds, [$kind])) : [...$this->kinds, $kind];
    }

    /** Warranty and end of life reminders by email, for the person signed in (RemindEquipment). */
    public function toggleReminders(EquipmentReminders $reminders): void
    {
        $reminders->set(auth()->user(), ! auth()->user()->equipment_reminders);
    }

    /** Makes the calendar feed link, or a new one that stops the old link working. */
    public function resetFeed(CalendarFeed $feed): void
    {
        /** @var User $user */
        $user = auth()->user();
        $this->feedUrl = $feed->urlFor($user, $feed->reset($user, $user));
    }

    public function remindersAction(): Action
    {
        return Action::make('reminders')->color('gray')
            ->label(fn () => auth()->user()->equipment_reminders ? 'Stop reminding me' : 'Remind me')
            ->action(fn () => $this->toggleReminders(app(EquipmentReminders::class)));
    }

    /** The first feed link: nothing to stop yet, so no confirmation. */
    public function getFeedAction(): Action
    {
        return Action::make('getFeed')->label('Get my calendar link')->color('gray')
            ->visible(fn () => $this->feedUrl === null && blank(auth()->user()->calendar_token_hash))
            ->action(fn () => $this->resetFeed(app(CalendarFeed::class)));
    }

    public function resetFeedAction(): Action
    {
        return Action::make('resetFeed')->label('Make a new link')->color('gray')
            ->visible(fn () => $this->feedUrl === null && filled(auth()->user()->calendar_token_hash))
            ->requiresConfirmation()
            ->modalHeading('Make a new calendar link')
            ->modalDescription('The link you have now stops working.')
            ->modalSubmitActionLabel('Make a new link')
            ->action(fn () => $this->resetFeed(app(CalendarFeed::class)));
    }

    /** The license or service a "Record renewal" button names, if this person may change it. */
    private function renewable(array $arguments): License|Service|null
    {
        $user = auth()->user();
        $record = match ($arguments['kind'] ?? null) {
            'license' => $user->can('licenses.manage') ? License::where('public_id', $arguments['id'] ?? '')->first() : null,
            'service' => $user->can('services.manage') ? Service::where('public_id', $arguments['id'] ?? '')->first() : null,
            default => null,
        };

        return $record?->status === 'active' ? $record : null;
    }

    /** Renewed: the expiry moves to the next one (a term later, or the date given) and the entry leaves the list. */
    public function renewAction(): Action
    {
        return Action::make('renew')->label('Record renewal')->color('gray')->size('xs')
            ->visible(fn (array $arguments) => $this->renewable($arguments) !== null)
            ->modalHeading(fn (array $arguments) => 'Renew '.(($r = $this->renewable($arguments)) instanceof License ? $r->label() : $r?->name))
            ->modalDescription('The old expiry stays in the activity log.')
            ->schema([DatePicker::make('expires_on')->label('Now expires')->required()->after('today')])
            ->fillForm(fn (array $arguments) => ['expires_on' => $this->renewable($arguments)?->nextExpiry()?->toDateString()])
            ->modalSubmitActionLabel('Save renewal')
            ->action(function (array $data, array $arguments) {
                $record = $this->renewable($arguments) ?? abort(404);
                $record instanceof License
                    ? app(Licenses::class)->renew(auth()->user(), $record, $data['expires_on'])
                    : app(Services::class)->renew(auth()->user(), $record, $data['expires_on']);
                Notification::make()->title('Renewed until '.$record->expires_on->toFormattedDateString())->success()->send();
            });
    }

    public function render(Renewals $renewals): View
    {
        $user = auth()->user();
        $first = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
        [$this->shownMonth, $this->shownYear] = [$first->month, $first->year];

        if ($this->view === 'list') {
            $entries = $renewals->upcoming(self::LIST_DAYS, $user, $this->kinds);
            [$from, $to] = [today(), today()->addDays(self::LIST_DAYS)];
            $soon = collect();
        } else {
            $from = $first->copy()->startOfWeek(Carbon::SUNDAY);
            $to = $first->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
            $entries = $renewals->between($from, $to, $user, $this->kinds);
            // Beside the month: the same as the list view, cut to 30 days, so nothing waits for the right month.
            $soon = $renewals->upcoming(self::SOON_DAYS, $user, $this->kinds);
        }

        return view('livewire.renewals.calendar', [
            'first' => $first,
            'from' => $from,
            'to' => $to,
            'byDay' => $entries->groupBy(fn (array $e) => $e['date']->toDateString()),
            'entries' => $entries,
            'soon' => $soon,
            'available' => Renewals::kindsFor($user),
            'remindersOn' => (bool) (app(Tenancy::class)->tenant()->settings['service_reminders'] ?? false),
        ]);
    }
}
