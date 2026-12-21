<?php

namespace App\Livewire\Settings;

use App\Auth\Oidc\OidcDebug;
use App\Auth\Oidc\OidcFlow;
use App\Auth\Oidc\OidcProvider;
use App\Auth\Oidc\SaveOidcSettings;
use App\Auth\RoleManager;
use App\Filament\Action;
use App\Models\OidcSettings;
use App\Models\Role;
use App\Support\SiteLinks;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::tenant')]
#[Title('Sign in')]
class SignInSettings extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(OidcProvider::onThisInstall(), 404);
        $this->authorize('settings.manage');
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $settings = OidcSettings::current();
        $this->form->fill(['display_name' => $settings?->display_name, 'issuer_url' => $settings?->issuer_url, 'client_id' => $settings?->client_id, 'client_secret' => null,
            'allowed_domains' => $settings?->allowed_domains ?? [], 'default_role_id' => $settings?->default_role_id]);
    }

    public function form(Schema $schema): Schema
    {
        $secretSet = OidcSettings::current() !== null;

        return $schema->statePath('data')->components([
            Section::make('OIDC provider')
                ->description(new HtmlString('The app you registered for TekStacks at your identity provider, such as Authentik, Keycloak or Microsoft Entra ID. '
                    .'<a href="'.e(app(SiteLinks::class)->help('self-hosting/oidc-sign-in.html')).'" target="_blank" rel="noopener" class="font-medium text-blue-500 hover:text-blue-600 dark:hover:text-blue-400">Setup guide</a>'))
                ->schema([
                    TextEntry::make('redirect_uri')->label('Redirect URI')->state(OidcFlow::redirectUri())->fontFamily(FontFamily::Mono)
                        ->formatStateUsing(fn (string $state) => new HtmlString(str_replace('/', '/<wbr>', e($state))))
                        ->copyable()->copyableState(OidcFlow::redirectUri())
                        ->helperText('Enter this at your provider as the app\'s redirect URI.'),
                    TextInput::make('display_name')->label('Name')->maxLength(60)->placeholder('Authentik')
                        ->helperText('Shown on the sign in button: "Sign in with Authentik". Leave blank to use the issuer\'s host.'),
                    TextInput::make('issuer_url')->label('Issuer URL')->required()->url()->maxLength(255)
                        ->placeholder('https://auth.example.com/application/o/tekstacks/')
                        ->helperText('Exactly as your provider writes it, including any trailing slash.'),
                    TextInput::make('client_id')->label('Client ID')->required()->maxLength(255),
                    TextInput::make('client_secret')->label('Client secret')->password()->maxLength(1000)
                        ->required(! $secretSet)
                        ->placeholder($secretSet ? 'Unchanged' : null)
                        ->helperText($secretSet ? 'A secret is saved. Leave this blank to keep it, or enter a new one to replace it.' : null)
                        ->dehydrateStateUsing(fn ($state) => filled($state) ? $state : null),
                ]),
            Section::make('New people')
                ->description('Who gets an account the first time they sign in with the provider. Everyone else is told to ask an Admin.')
                ->schema([
                    TagsInput::make('allowed_domains')->label('Allowed email domains')->placeholder('example.com')
                        ->helperText('A person whose provider confirms an email at one of these domains joins with the role below. Only the exact domain matches, not its subdomains. Leave empty to add people only by invitation.'),
                    Select::make('default_role_id')->label('Role for new people')
                        ->options(fn () => app(RoleManager::class)->roles(app(Tenancy::class)->tenant())
                            ->reject(fn (Role $role) => $role->isAdmin())->pluck('name', 'public_id')->all())
                        ->publicIds(Role::class)
                        ->helperText('Admin is not offered: an Admin is always invited.'),
                ]),
        ]);
    }

    public function save(SaveOidcSettings $writes): void
    {
        $data = $this->form->getState();

        try {
            $writes->save(auth()->user(), $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        } catch (Conflict $e) {
            Notification::make()->title('Not saved')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->fillForm();
        Notification::make()->title('Saved')->success()->send();
    }

    public function testIssuer(SaveOidcSettings $writes): void
    {
        $result = $writes->test(auth()->user(), (string) ($this->data['issuer_url'] ?? ''));

        Notification::make()->title($result->found ? 'Issuer found' : 'Issuer not found')->body($result->message)
            ->{$result->found ? 'success' : 'danger'}()->persistent()->send();
    }

    public function onlyWayInAction(): Action
    {
        $label = fn () => OidcFlow::label(OidcSettings::current());

        return Action::make('onlyWayIn')->label(fn () => "Only allow sign in with {$label()}")
            ->visible(fn () => OidcSettings::current()?->only_way_in === false)
            ->requiresConfirmation()
            ->modalHeading(fn () => "Only allow sign in with {$label()}?")
            ->modalDescription(fn () => "Passwords, passkeys, emailed codes and authenticator apps stop working for everyone, you included. If {$label()} stops working, only someone with access to the server can turn this off.")
            ->modalSubmitActionLabel('Turn it on')
            ->action(function (SaveOidcSettings $writes) {
                try {
                    $writes->onlyWayIn(auth()->user(), true);
                } catch (Conflict $e) {
                    Notification::make()->title('Not turned on')->body($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title('Turned on')->success()->send();
            });
    }

    public function allowLocalAction(): Action
    {
        return Action::make('allowLocal')->label('Allow the other ways to sign in')->color('gray')
            ->visible(fn () => OidcSettings::current()?->only_way_in === true)
            ->requiresConfirmation()
            ->modalDescription('Passwords, passkeys, emailed codes and authenticator apps work again.')
            ->modalSubmitActionLabel('Allow them')
            ->action(function (SaveOidcSettings $writes) {
                $writes->onlyWayIn(auth()->user(), false);
                Notification::make()->title('Turned off')->success()->send();
            });
    }

    public function debugOnAction(): Action
    {
        $label = fn () => OidcFlow::label(OidcSettings::current());

        return Action::make('debugOn')->label('Turn on debug')->color('gray')
            ->visible(fn () => OidcSettings::current()?->debug === false)
            ->requiresConfirmation()
            ->modalHeading('Turn on debug?')
            ->modalDescription(fn () => "The next person to sign in with {$label()}, whoever it is, has what {$label()} sent about them shown here, such as their name and email, for five minutes.")
            ->modalSubmitActionLabel('Turn it on')
            ->action(function (SaveOidcSettings $writes) {
                $writes->debug(auth()->user(), true);
                Notification::make()->title('Debug turned on')->success()->send();
            });
    }

    public function debugOffAction(): Action
    {
        return Action::make('debugOff')->label('Turn off debug')->color('gray')
            ->visible(fn () => OidcSettings::current()?->debug === true)
            ->action(function (SaveOidcSettings $writes) {
                $writes->debug(auth()->user(), false);
                Notification::make()->title('Debug turned off')->success()->send();
            });
    }

    public function render(): View
    {
        $settings = OidcSettings::current();

        return view('livewire.settings.sign-in', [
            'settings' => $settings,
            'label' => $settings ? OidcFlow::label($settings) : null,
            'signedInAfterTest' => $settings && SaveOidcSettings::signedInAfterTest(auth()->user(), $settings),
            'attempt' => $settings ? app(OidcDebug::class)->latest() : null,
        ]);
    }
}
