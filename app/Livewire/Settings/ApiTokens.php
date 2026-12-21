<?php

namespace App\Livewire\Settings;

use App\Api\ApiTokens as Tokens;
use App\Auth\PasskeyRejected;
use App\Auth\Passkeys;
use App\Auth\Permissions;
use App\Auth\SignIn\SignInProviders;
use App\Auth\StepUp;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Mail\MailSwitch;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration, API tokens: make a token with its own permissions, for all
 * clients or one, with an expiry; rename it; rotate its secret; revoke it. Needs settings.manage. Making or rotating one
 * asks for a step up: the password, or a passkey for someone who has only passkeys. A secret is shown once, here, and
 * never again.
 */
#[Layout('layouts::tenant')]
#[Title('API tokens')]
class ApiTokens extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** The token just made, shown once until dismissed. */
    #[Locked]
    public ?string $newToken = null;

    #[Locked]
    public ?string $newTokenName = null;

    public function mount(): void
    {
        $this->authorize('settings.manage');
    }

    public function table(Table $table): Table
    {
        $clients = app(Tenancy::class)->tenant()->managesClients();

        return $table
            ->query(ApiToken::query()->with(['createdBy', 'organization']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()
                    ->badge(fn (ApiToken $t) => ! $t->isUsable())
                    ->color(fn (ApiToken $t) => $t->isUsable() ? null : 'gray')
                    ->description(fn (ApiToken $t) => match (true) {
                        $t->isRevoked() => 'Revoked '.$t->revoked_at->local()->toFormattedDateString(),
                        $t->isExpired() => 'Expired',
                        $t->inOverlap() => 'Rotated '.$t->rotated_at->local()->toFormattedDateString().', old secret works until '.$t->previous_expires_at->local()->format('M j, g:i A'),
                        $t->rotated_at !== null => 'Rotated '.$t->rotated_at->local()->toFormattedDateString(),
                        default => null,
                    }),
                TextColumn::make('createdBy.name')->label('Made by')->placeholder('Nobody recorded'),
                TextColumn::make('created_at')->label('Made on')->date()->sortable(),
                TextColumn::make('summary')->label('Permissions')->state(fn (ApiToken $t) => self::summary($t))->wrap(),
                TextColumn::make('clients')->label('Clients')->visible($clients)->state(fn (ApiToken $t) => $t->organization?->name ?? 'All clients'),
                TextColumn::make('expires_at')->label('Expires')->date()->placeholder('Never')->sortable(),
                TextColumn::make('last_used_at')->label('Last used')->since()->placeholder('Never')->sortable()
                    ->description(fn (ApiToken $t) => $t->last_used_ip),
            ])
            ->headerActions([
                Action::make('create')->label('Make a token')->modalWidth('2xl')->modalSubmitActionLabel('Make token')
                    ->schema(fn () => [
                        TextInput::make('name')->required()->maxLength(80)->placeholder('RMM sync')
                            ->helperText('What uses it, so you know what breaks if it is revoked.'),
                        CheckboxList::make('permissions')->required()->options(self::permissionOptions())->columns(2)->bulkToggleable()
                            ->helperText('Only what it needs. Adding or editing includes seeing. Permissions are fixed once it is made; for different ones, make a new token.'),
                        ...($clients ? [Select::make('client')->label('Clients')->required()->default('all')->selectablePlaceholder(false)
                            ->options(fn () => ['all' => 'All clients'] + Organization::query()->orderBy('name')->pluck('name', 'public_id')->all())] : []),
                        Select::make('expires')->label('Expires')->required()->default('365')->selectablePlaceholder(false)
                            ->options(['30' => 'In 30 days', '90' => 'In 90 days', '365' => 'In a year', 'never' => 'Never']),
                        ...($this->asksPassword() ? [TextInput::make('confirmable_password')->label('Your password, to confirm it is you')->password()->required()] : []),
                    ])
                    ->action(function (array $data, Tokens $tokens) {
                        $this->authorize('settings.manage');
                        if (! self::onForm(fn () => $this->steppedUp($data))) {
                            return;
                        }
                        $client = ($data['client'] ?? 'all') === 'all' ? null : Organization::where('public_id', $data['client'])->firstOrFail();
                        [$token, $plain] = self::onForm(fn () => $tokens->make(auth()->user(), [
                            'name' => $data['name'],
                            'permissions' => $data['permissions'] ?? [],
                            'expires_in_days' => $data['expires'] === 'never' ? null : (int) $data['expires'],
                        ], $client));
                        $this->newToken = $plain;
                        $this->newTokenName = $token->name;
                        Notification::make()->title("{$token->name} is ready")->body('Copy the token now. It is not shown again.')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->label('Rename')->icon('heroicon-o-pencil-square')
                    ->schema([TextInput::make('name')->required()->maxLength(80)])
                    ->fillForm(fn (ApiToken $t) => ['name' => $t->name])
                    ->action(function (ApiToken $t, array $data, Tokens $tokens) {
                        $this->authorize('settings.manage');
                        self::onForm(fn () => $tokens->rename(auth()->user(), $t, $data['name']));
                        Notification::make()->title('Renamed')->success()->send();
                    }),
                Action::make('rotate')->label('Rotate')->icon('heroicon-o-arrow-path')
                    ->visible(fn (ApiToken $t) => $t->isUsable())
                    ->requiresConfirmation()
                    ->modalHeading(fn (ApiToken $t) => "Rotate {$t->name}?")
                    ->modalDescription('The same token gets a new secret, shown once; its permissions, clients, expiry and history stay. The old secret keeps working for the time you pick, so whatever uses it can switch without downtime. '.self::adminsTold())
                    ->modalSubmitActionLabel('Rotate')
                    ->schema(fn () => [
                        Select::make('overlap')->label('The old secret stops working')->required()->default('1440')->selectablePlaceholder(false)
                            ->options(collect(Tokens::ROTATION_OVERLAPS)->mapWithKeys(fn (string $label, int $minutes) => [(string) $minutes => $label])->all()),
                        ...($this->asksPassword() ? [TextInput::make('confirmable_password')->label('Your password, to confirm it is you')->password()->required()] : []),
                    ])
                    ->action(function (ApiToken $t, array $data, Tokens $tokens) {
                        $this->authorize('settings.manage');
                        if (! self::onForm(fn () => $this->steppedUp($data))) {
                            return;
                        }
                        try {
                            $plain = self::onForm(fn () => $tokens->rotate(auth()->user(), $t, (int) $data['overlap']));
                        } catch (Conflict $e) {
                            Notification::make()->title($e->getMessage())->warning()->send();

                            return;
                        }
                        $this->newToken = $plain;
                        $this->newTokenName = $t->name;
                        Notification::make()->title("{$t->name} has a new secret")->body('Copy it now. It is not shown again.')->success()->send();
                    }),
                Action::make('revoke')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (ApiToken $t) => ! $t->isRevoked())
                    ->requiresConfirmation()
                    ->modalHeading(fn (ApiToken $t) => "Revoke {$t->name}?")
                    ->modalDescription('Anything using it, or an old secret still in its overlap, is refused from its next request. This cannot be undone; it stays listed for the record. '.self::adminsTold())
                    ->modalSubmitActionLabel('Revoke')
                    ->action(function (ApiToken $t, Tokens $tokens) {
                        $this->authorize('settings.manage');
                        try {
                            $tokens->revoke(auth()->user(), $t);
                        } catch (Conflict $e) {
                            Notification::make()->title($e->getMessage())->warning()->send();

                            return;
                        }
                        Notification::make()->title("{$t->name} is revoked")->success()->send();
                    }),
            ]))
            ->emptyStateHeading('No API tokens yet')
            ->emptyStateDescription('Make one for each integration or script, with only the permissions it needs.');
    }

    /**
     * Runs a write and puts what it refuses on the open form's fields.
     *
     * @template T
     *
     * @param  \Closure(): T  $run
     * @return T
     */
    private static function onForm(\Closure $run): mixed
    {
        try {
            return $run();
        } catch (ValidationException $e) {
            $fields = ['expires_in_days' => 'expires'];
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn ($m, string $key) => ['mountedActions.0.data.'.($fields[$key] ?? explode('.', $key)[0]) => $m])->all());
        }
    }

    public function dismissToken(): void
    {
        $this->newToken = null;
        $this->newTokenName = null;
    }

    /** Someone with a password confirms it in the form, unless they did within the step up window. */
    private function asksPassword(): bool
    {
        return auth()->user()->password !== null && ! StepUp::confirmed('web');
    }

    /**
     * Someone with only passkeys confirms with one first (the banner on the page). Someone with neither signed in with
     * a sign in provider, whose sign in may be the check, as for the Vault.
     *
     * @param  array<string, mixed>  $data
     */
    private function steppedUp(array $data): bool
    {
        $user = auth()->user();
        if (StepUp::confirmed('web')) {
            return true;
        }
        if ($user->password !== null) {
            StepUp::confirmPassword($user, 'web', (string) ($data['confirmable_password'] ?? ''));

            return true;
        }
        if ($user->passkeys()->exists()) {
            Notification::make()->title('Confirm with your passkey first')->body('Use Confirm with your passkey at the top of the page, then try again.')->warning()->send();

            return false;
        }
        if (! app(SignInProviders::class)->stepUpWithoutCredentials()) {
            Notification::make()->title('Add a passkey first')->body('Add a passkey under Security, then try again.')->warning()->send();

            return false;
        }

        return true;
    }

    public function needsPasskey(): bool
    {
        $user = auth()->user();

        return $user->password === null && ! StepUp::confirmed('web') && $user->passkeys()->exists();
    }

    /** @return array<string, mixed> */
    public function passkeyStepUpOptions(): array
    {
        return app(Passkeys::class)->assertionOptions(auth()->user(), 'web');
    }

    /** @param  array<string, mixed>  $credential */
    public function confirmWithPasskey(array $credential): void
    {
        try {
            app(Passkeys::class)->verify($credential, auth()->user(), 'web');
        } catch (PasskeyRejected $e) {
            throw ValidationException::withMessages(['passkey' => $e->getMessage()]);
        }
        StepUp::stampPasskey('web');
        Notification::make()->title('Confirmed. You can make or rotate a token now.')->success()->send();
    }

    /** @return array<string, string> each permission a token may hold, labeled as on the Roles page */
    public static function permissionOptions(): array
    {
        return collect(Permissions::details())
            ->flatMap(fn (array $group, string $name) => collect($group)->map(fn (array $p) => "{$name}: {$p['label']}"))
            ->only(ApiToken::PERMISSIONS)
            ->all();
    }

    /** The permissions in short: each stack, and whether it may see or also change. */
    public static function summary(ApiToken $token): string
    {
        return collect($token->permissions())
            ->groupBy(fn (string $p) => explode('.', $p)[0])
            ->map(fn ($perms, string $stack) => ucfirst($stack).' ('.$perms->map(fn (string $p) => explode('.', $p)[1])->implode(', ').')')
            ->implode('; ');
    }

    /** Where the Admins hear about a token: their Inbox while mail is off. */
    private static function adminsTold(): string
    {
        return MailSwitch::off() ? 'Every Admin is told in their Inbox.' : 'Every Admin is emailed.';
    }

    public function render(): View
    {
        return view('livewire.settings.api-tokens', [
            'mailOff' => MailSwitch::off(),
            'passkeyAddress' => $this->needsPasskey() && ! app(Passkeys::class)->availableOn(request()->getHost())
                ? app(Tenancy::class)->tenant()->subdomainHost() : null,
        ]);
    }
}
