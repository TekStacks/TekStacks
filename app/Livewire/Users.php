<?php

namespace App\Livewire;

use App\Actions\Users\CancelEmailChange;
use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\InviteUser;
use App\Actions\Users\MakeInvitationLink;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ReleaseEmail;
use App\Actions\Users\ResendInvitation;
use App\Actions\Users\ResetSignIn;
use App\Actions\Users\SendPasswordReset;
use App\Actions\Users\UpdateUserDetails;
use App\Auth\Permissions;
use App\Auth\RoleManager;
use App\Auth\SignIn\LinkedAdmins;
use App\Auth\SignIn\SignInProviders;
use App\Auth\StepUp;
use App\Billing\SeatsFull;
use App\Demo\Demo;
use App\Features\CompanyLimits;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Mail\BounceHint;
use App\Mail\MailSwitch;
use App\Models\EmailSuppression;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Slots\Slot;
use App\Slots\SlotRegistry;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The tenant's users: invite, change role, deactivate. The rules live in the
 * actions; this page only collects input. Requires users.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Users')]
class Users extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** A join link just made with mail off, shown once in the inviteLink modal until the inviter confirms they saved it. */
    #[Locked]
    public ?string $inviteLink = null;

    #[Locked]
    public ?string $inviteLinkFor = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('users.manage'), 403);
    }

    private function showInviteLink(User $user, MakeInvitationLink $makeLink): void
    {
        $this->inviteLink = $makeLink(auth()->user(), $user);
        $this->inviteLinkFor = $user->name;
        $this->replaceMountedAction('inviteLink');
    }

    /**
     * The join link, shown once. It closes only through Done, which asks whether the link was saved, as
     * an API token does: it is never shown again.
     */
    public function inviteLinkAction(): Action
    {
        return Action::make('inviteLink')
            ->modalHeading(fn () => "Copy the join link for {$this->inviteLinkFor}")
            ->modalDescription('This install sends no email, so send them this link yourself, in a message or a document. It works once, for '.UserInvited::VALID_DAYS.' days. This is the only time it is shown.')
            ->modalContent(fn () => view('livewire.users-invite-link', ['link' => $this->inviteLink]))
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            ->modalCloseButton(false)
            ->modalCancelAction(false)
            ->modalSubmitAction(false)
            ->extraModalFooterActions([
                Action::make('inviteLinkSaved')->label('Done')
                    ->requiresConfirmation()
                    ->cancelParentActions()
                    ->modalHeading('Did you save the link?')
                    ->modalDescription('It is not shown again. If it is lost, use Copy a new link on their row, which voids this one.')
                    ->modalSubmitActionLabel('Yes, close')
                    ->modalCancelActionLabel('Back to the link')
                    ->action(function () {
                        $this->inviteLink = null;
                        $this->inviteLinkFor = null;
                    }),
            ]);
    }

    /** The company's roles, built in and its own. @return array<string, string> */
    private static function roleOptions(): array
    {
        return app(RoleManager::class)->roles(app(Tenancy::class)->tenant())->pluck('name', 'name')->all();
    }

    private static function status(User $user): string
    {
        return match (true) {
            ! $user->isActive() => 'Deactivated',
            $user->isInvitationPending() => 'Invited',
            default => 'Active',
        };
    }

    /**
     * Runs an action's rule checks so their messages land where Filament shows them: field errors under
     * the open form, anything else as a notification.
     */
    private static function seatsFull(): bool
    {
        return app(CompanyLimits::class)->seatsFull(app(Tenancy::class)->tenant());
    }

    /** Where an Admin adds seats, as the bound limits say; null for anyone else or when the company buys none. */
    private static function addSeatsUrl(): ?string
    {
        return auth()->user()->can('billing.manage') ? app(CompanyLimits::class)->addSeatsUrl(app(Tenancy::class)->tenant()) : null;
    }

    /** "In order to invite an 11th person, you must add a team member to your plan, click here to do that." */
    private static function seatMessage(string $verb): HtmlString
    {
        $sentence = e(SeatsFull::at(app(CompanyLimits::class)->usersInUse(app(Tenancy::class)->tenant()))->sentence($verb));
        $url = self::addSeatsUrl();

        return new HtmlString(match (true) {
            $url !== null => $sentence.', <a class="font-medium text-blue-500 underline hover:text-blue-600" href="'.e($url).'">click here to do that</a>.',
            auth()->user()->can('billing.manage') => $sentence.'.',
            default => $sentence.'. Ask an Admin to add one on Billing.',
        });
    }

    private static function toSeats(): mixed
    {
        return ($url = self::addSeatsUrl()) !== null ? redirect()->to($url) : null;
    }

    /** Every seat is taken: the message, linking to where seats are added. */
    private static function refuseForSeats(SeatsFull $e, string $verb): void
    {
        $url = self::addSeatsUrl();
        Notification::make()->title($e->sentence($verb).($url !== null ? ',' : '.'))->danger()->persistent()
            ->actions($url !== null ? [Action::make('addSeat')->label('click here to do that')->link()->url($url)] : [])->send();
    }

    private static function attempt(Closure $run): bool
    {
        try {
            $run();

            return true;
        } catch (ValidationException $e) {
            $fields = ['name', 'email', 'confirmable_password'];
            $onForm = collect($e->errors())->filter(fn ($m, $key) => in_array($key, $fields, true));
            if ($onForm->isNotEmpty()) {
                throw ValidationException::withMessages($onForm->mapWithKeys(fn ($m, $key) => ['mountedActions.0.data.'.$key => $m])->all());
            }
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

            return false;
        }
    }

    /** What happens to a released user's address when they come back. */
    private static function formerEmailNote(User $user): ?string
    {
        if ($user->former_email === null) {
            return null;
        }
        $holder = ReactivateUser::formerEmailHolder($user);

        return $holder !== null
            ? "{$user->former_email} now belongs to {$holder->name}, so it cannot be given back. They come back as {$user->email}."
            : "They come back as {$user->email}, unless you give back their former email.";
    }

    /** Anyone but yourself, other Admins included; your own account is changed on your Security page. */
    private static function mayManage(User $user): bool
    {
        return ! $user->is(auth()->user());
    }

    public function table(Table $table): Table
    {
        $slots = app(SlotRegistry::class);

        return $table
            ->query(User::query()->with(['roles', ...$slots->with(Slot::Users, auth()->user())]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(['email', 'former_email'])->sortable()
                    // A released user shows the address they had; a hard bounce or a spam complaint stops all mail to the address.
                    ->description(fn (User $user) => $user->former_email !== null ? 'Formerly '.$user->former_email : match (EmailSuppression::where('email', strtolower($user->email))->value('reason')) {
                        EmailSuppression::BOUNCE => app(BounceHint::class)->text(),
                        EmailSuppression::COMPLAINT => 'Marked our email as spam: no mail is sent to this address.',
                        EmailSuppression::MANUAL => 'No mail is sent to this address.',
                        default => null,
                    })
                    ->color(fn (User $user) => EmailSuppression::isSuppressed($user->email) ? 'danger' : null),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('status')->badge()
                    ->state(fn (User $user) => self::status($user))
                    ->color(fn (string $state) => match ($state) {
                        'Active' => 'success',
                        'Invited' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('last_login_at')->label('Last sign in')->since()->sortable()->placeholder('Never'),
                ...$slots->columns(Slot::Users, auth()->user()),
            ])
            // People who left stay out of the list Admins work from; the filter finds them.
            ->filters([
                TernaryFilter::make('deactivated')->label('Deactivated')
                    ->placeholder('Hide deactivated')->trueLabel('Only deactivated')->falseLabel('Hide deactivated')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('deactivated_at'),
                        false: fn (Builder $query) => $query->whereNull('deactivated_at'),
                        blank: fn (Builder $query) => $query->whereNull('deactivated_at'),
                    ),
            ])
            ->headerActions([
                Action::make('invite')
                    ->label('Invite user')
                    ->disabled(Demo::active())
                    ->tooltip(Demo::active() ? 'Not in the demo' : null)
                    // With every seat taken, the button says so before any form.
                    ->modalHeading(fn () => self::seatsFull() ? 'Your team is full' : null)
                    ->modalDescription(fn () => self::seatsFull() ? self::seatMessage('invite') : null)
                    ->modalSubmitActionLabel(fn () => self::seatsFull() ? 'Add team members' : null)
                    ->modalSubmitAction(fn () => self::seatsFull() && self::addSeatsUrl() === null ? false : null)
                    ->schema(fn () => self::seatsFull() ? [] : [
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('email')->email()->required()->maxLength(255)
                            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                                if (User::where('email', Str::lower(trim((string) $value)))->exists()) {
                                    $fail('Someone with that email is already a user here.');
                                }
                            }),
                        Select::make('role')->options(self::roleOptions())->default('Technician')->required(),
                    ])
                    ->action(function (array $data, InviteUser $invite, MakeInvitationLink $makeLink, Action $action) {
                        if (self::seatsFull()) {
                            return self::toSeats();
                        }
                        try {
                            $user = $invite(auth()->user(), $data['name'], $data['email'], $data['role']);
                        } catch (SeatsFull $e) {
                            self::refuseForSeats($e, 'invite');
                            $action->halt();
                        }
                        if (MailSwitch::off()) {
                            $this->showInviteLink($user, $makeLink);

                            return;
                        }
                        Notification::make()->title("Invitation sent to {$data['email']}")->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('changeRole')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->label('Change role')
                    ->icon('heroicon-o-key')
                    ->schema([
                        Select::make('role')->options(self::roleOptions())->required()
                            ->rule(fn (User $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                                if ($value !== Permissions::ADMIN && $record->isLastActiveAdmin()) {
                                    $fail('The company needs at least one active Admin. Make someone else an Admin first.');
                                } elseif ($value !== Permissions::ADMIN && $only = LinkedAdmins::lastFor($record)) {
                                    $fail(LinkedAdmins::refusal($only));
                                }
                            }),
                    ])
                    ->fillForm(fn (User $user) => ['role' => $user->roles->first()?->name])
                    ->action(function (User $user, array $data, ChangeUserRole $change) {
                        $change(auth()->user(), $user, $data['role']);
                        Notification::make()->title("{$user->name} is now {$data['role']}")->success()->send();
                    }),
                Action::make('cancelEmailChange')
                    ->label(fn (User $user) => 'Cancel the change to '.$user->pending_email)
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn (User $user) => $user->pending_email_by !== null && $user->pending_email_expires_at?->isFuture() && auth()->user()->can('users.manage'))
                    ->requiresConfirmation()
                    ->action(function (User $user, CancelEmailChange $cancel) {
                        $cancel(auth()->user(), $user);
                        Notification::make()->title('Email change canceled')->success()->send();
                    }),
                Action::make('editDetails')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->label('Edit name and email')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (User $user) => self::mayManage($user))
                    ->modalDescription(fn () => MailSwitch::off()
                        ? 'This install sends no email, so a new email applies at once and they are told in their Inbox.'
                        : 'A new email changes only when that address confirms the link sent to it. Until then everything still goes to the current one, which is told.')
                    ->schema(fn (User $user) => [
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('email')->email()->required()->maxLength(255),
                    ])
                    ->fillForm(fn (User $user) => ['name' => $user->name, 'email' => $user->email])
                    ->action(function (User $user, array $data, UpdateUserDetails $update, MakeInvitationLink $makeLink) {
                        $was = $user->email;
                        if (self::attempt(fn () => $update(auth()->user(), $user, $data['name'], $data['email'] ?? $user->email))) {
                            $fresh = $user->fresh();
                            // With mail off a corrected invitee gets a fresh join link to copy, in place of a mailed invite.
                            if (MailSwitch::off() && $fresh->isActive() && $fresh->isInvitationPending() && $fresh->email !== $was) {
                                $this->showInviteLink($fresh, $makeLink);

                                return;
                            }
                            Notification::make()->title($fresh->pending_email_by ? "Saved. {$fresh->pending_email} gets a link to confirm it." : "{$fresh->name} updated")->success()->send();
                        }
                    }),
                Action::make('sendPasswordReset')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->label('Send password reset')
                    ->icon('heroicon-o-lock-closed')
                    ->visible(fn (User $user) => MailSwitch::on() && self::mayManage($user) && ! $user->isInvitationPending() && ! app(SignInProviders::class)->onlyWayIn(app(Tenancy::class)->tenant()))
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $user) => "{$user->email} gets a link to choose a new password. Their current password keeps working until they do.")
                    ->modalSubmitActionLabel('Send')
                    ->action(function (User $user, SendPasswordReset $send) {
                        if (self::attempt(fn () => $send(auth()->user(), $user))) {
                            Notification::make()->title("Reset link sent to {$user->email}")->success()->send();
                        }
                    }),
                Action::make('resetSignIn')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->label('Reset sign in')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->color('danger')
                    ->visible(fn (User $user) => self::mayManage($user) && ($user->hasEnabledTotp() || $user->passkeys()->exists()))
                    ->modalHeading(fn (User $user) => "Reset {$user->name}'s sign in")
                    ->modalDescription(fn () => 'For someone who lost their phone or security key. Their authenticator app and passkeys are removed and their sessions signed out; they sign in with their password and set them up again. '
                        .(MailSwitch::off() ? 'They are told in their Inbox.' : 'They are emailed.'))
                    ->schema(fn () => auth()->user()->password !== null && ! StepUp::confirmed('web')
                        ? [TextInput::make('confirmable_password')->label('Your password, to confirm it is you')->password()->required()]
                        : [])
                    ->modalSubmitActionLabel('Reset')
                    ->action(function (User $user, array $data, ResetSignIn $reset) {
                        $done = self::attempt(function () use ($user, $data, $reset) {
                            if (auth()->user()->password !== null && ! StepUp::confirmed('web')) {
                                StepUp::confirmPassword(auth()->user(), 'web', (string) ($data['confirmable_password'] ?? ''));
                            }
                            $reset(auth()->user(), $user);
                        });
                        if ($done) {
                            Notification::make()->title("{$user->name}'s sign in was reset")->success()->send();
                        }
                    }),
                Action::make('resendInvitation')
                    ->label('Resend invitation')
                    ->icon('heroicon-o-envelope')
                    ->visible(fn (User $user) => MailSwitch::on() && $user->isActive() && $user->isInvitationPending())
                    ->action(function (User $user, ResendInvitation $resend) {
                        $resend(auth()->user(), $user);
                        Notification::make()->title("Invitation sent again to {$user->email}")->success()->send();
                    }),
                // With mail off, in place of Resend: a new join link, which voids the one given before.
                Action::make('copyInviteLink')
                    ->label('Copy a new link')
                    ->icon('heroicon-o-link')
                    ->visible(fn (User $user) => MailSwitch::off() && $user->isActive() && $user->isInvitationPending())
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $user) => "A new join link for {$user->name}")
                    ->modalDescription('The link you gave them before stops working at once. The new one is shown once.')
                    ->modalSubmitActionLabel('Make a new link')
                    ->action(fn (User $user, MakeInvitationLink $makeLink) => $this->showInviteLink($user, $makeLink)),
                ...$slots->rowActions(Slot::Users, auth()->user()),
                Action::make('deactivate')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('They are signed out everywhere at once and cannot sign in. Their history is kept.')
                    ->visible(fn (User $user) => $user->isActive() && ! $user->is(auth()->user()) && ! $user->isLastActiveAdmin())
                    ->action(function (User $user, DeactivateUser $deactivate) {
                        if (self::attempt(fn () => $deactivate(auth()->user(), $user))) {
                            Notification::make()->title("{$user->name} is deactivated")->success()->send();
                        }
                    }),
                Action::make('releaseEmail')
                    ->hidden(fn (User $user) => Demo::protects($user))
                    ->label('Release email')
                    ->icon('heroicon-o-at-symbol')
                    ->color('danger')
                    ->visible(fn (User $user) => ! $user->isActive() && $user->former_email === null)
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $user) => "{$user->email} is free for someone else at once. Their email becomes a placeholder and {$user->email} is kept as their former email. Nothing is sent.")
                    ->modalSubmitActionLabel('Release')
                    ->action(function (User $user, ReleaseEmail $release) {
                        $old = $user->email;
                        if (self::attempt(fn () => $release(auth()->user(), $user))) {
                            Notification::make()->title("{$old} is released")->success()->send();
                        }
                    }),
                Action::make('reactivate')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (User $user) => ! $user->isActive())
                    // A released user is asked about their former email, and anyone a package's field applies to
                    // about that (Slot::Reactivate); anyone else is reactivated at once.
                    ->modal(fn (User $user) => self::seatsFull() || $user->former_email !== null || self::reactivateFields($user) !== [])
                    ->modalHeading(fn (User $user) => self::seatsFull() ? 'Your team is full' : "Reactivate {$user->name}")
                    ->modalDescription(fn (User $user) => self::seatsFull() ? self::seatMessage('turn on') : self::formerEmailNote($user))
                    ->modalSubmitActionLabel(fn () => self::seatsFull() ? 'Add team members' : 'Reactivate')
                    ->modalSubmitAction(fn () => self::seatsFull() && self::addSeatsUrl() === null ? false : null)
                    ->schema(fn (User $user) => self::seatsFull() ? [] : array_values(array_filter([
                        $user->former_email !== null && ReactivateUser::formerEmailHolder($user) === null
                            ? Checkbox::make('give_back_email')->label("Give back {$user->former_email}") : null,
                        ...self::reactivateFields($user),
                    ])))
                    ->action(function (User $user, array $data, ReactivateUser $reactivate) {
                        if (self::seatsFull()) {
                            return self::toSeats();
                        }
                        try {
                            $reactivate(auth()->user(), $user, (bool) ($data['give_back_email'] ?? false), Arr::except($data, ['give_back_email']));
                        } catch (SeatsFull $e) {
                            self::refuseForSeats($e, 'turn on');

                            return;
                        } catch (ValidationException $e) {
                            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();

                            return;
                        }
                        Notification::make()->title("{$user->name} is active again")->success()->send();
                    }),
            ]));
    }

    /** @return list<SchemaComponent> The fields packages add to the Reactivate modal for this person. */
    private static function reactivateFields(User $user): array
    {
        return app(SlotRegistry::class)->fields(Slot::Reactivate, $user, auth()->user());
    }

    public function render(): View
    {
        $tenant = app(Tenancy::class)->tenant();
        $seats = app(CompanyLimits::class)->seats($tenant);
        $decreasing = $seats !== null ? app(CompanyLimits::class)->seatsDecreasing($tenant) : null;

        return view('livewire.users', [
            'seats' => $seats,
            'addSeatsUrl' => $seats !== null ? self::addSeatsUrl() : null,
            'teamMembers' => app(CompanyLimits::class)->usersInUse($tenant),
            'paidSeats' => $decreasing['seats'] ?? null,
            'decreaseFrom' => $decreasing['until'] ?? null,
            'explanations' => app(SlotRegistry::class)->explanations(Slot::Users, auth()->user()),
            'sections' => app(SlotRegistry::class)->sections([Slot::Users], auth()->user()),
        ]);
    }
}
