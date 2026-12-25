<?php

namespace App\Providers;

use App\Admin\ReservedDomains;
use App\Admin\UsageRows;
use App\Api\Reference\InstalledEndpoints;
use App\Assets\CustomFieldTargets;
use App\Assets\Lifecycle;
use App\Audit\ActorTypes;
use App\Audit\AuditContext;
use App\Audit\NamedKeyRegistry;
use App\Auth\Oidc\OidcProvider;
use App\Auth\Passkeys;
use App\Auth\Passwords\ResetLink;
use App\Auth\Passwords\UserPasswordBrokerManager;
use App\Auth\PermissionRegistry;
use App\Auth\SignIn\SignInProviders;
use App\Auth\SignInContinuations;
use App\Auth\SignInRedirects;
use App\Backup\NightlyBackup;
use App\Billing\OwnedDataRegistry;
use App\Console\Overrides\Horizon;
use App\Console\Overrides\Migrate;
use App\Console\Overrides\QueueWork;
use App\Demo\Demo;
use App\Demo\DemoRegistry;
use App\Docs\PageAdditions;
use App\Exports\ExportRegistry;
use App\Features\FeatureRegistry;
use App\Files\FileDisks;
use App\Frontend\AnalyticsScripts;
use App\Frontend\PageScripts;
use App\Http\Middleware\CheckSessionGeneration;
use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\ResolveTenant;
use App\Http\Resources\ActorResolver;
use App\Http\Resources\RequestActor;
use App\Imports\Sources;
use App\Install\InstallWindow;
use App\Listeners\AuditAuthEvents;
use App\Livewire\Synthesizers\PublicIdModelSynth;
use App\Maps\AmazonLocation;
use App\Maps\MapProvider;
use App\Maps\NoMapProvider;
use App\Maps\OpenStreetMap;
use App\Models\User;
use App\Modules\CoreVersion;
use App\Modules\ModuleRegistry;
use App\Modules\ScheduleRegistry;
use App\Monitoring\ScheduleHeartbeats;
use App\Navigation\NavigationRegistry;
use App\Notifications\NotificationTargets;
use App\Services\Checks\Mail\SmtpCheck;
use App\Services\Checks\Mail\SmtpProbe;
use App\Services\Checks\Mail\StreamSmtpProbe;
use App\Slots\SlotRegistry;
use App\Support\LinkToken;
use App\Support\PublicIds;
use App\Tenancy\CompanyCreatedRegistry;
use App\Tenancy\Tenancy;
use App\Update\GitRelease;
use App\Update\ReleaseSource;
use App\Update\TarballRelease;
use App\Vault\ServerKey;
use App\Vault\VaultModes;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Iodev\Whois\Loaders\ILoader;
use Iodev\Whois\Loaders\SocketLoader;
use Laravel\Horizon\Console\HorizonCommand;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Toasts show names as text, never as HTML (App\Filament\Notification).
        $this->app->bind(Notification::class, \App\Filament\Notification::class);

        // Reset tokens are kept per person, never per address, which several companies can share.
        $this->app->extend('auth.password', fn ($manager, $app) => new UserPasswordBrokerManager($app));

        // Scoped, not singleton: one tenant per request or job, never carried
        // into the next one by a long running worker.
        $this->app->scoped(Tenancy::class);
        $this->app->scoped(AuditContext::class);

        // Read once at boot: what mounts the install routes is what the request is served by.
        $this->app->singleton(InstallWindow::class);

        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(ScheduleRegistry::class);
        $this->app->singleton(NightlyBackup::class);
        $this->app->singleton(NavigationRegistry::class);
        $this->app->singleton(SlotRegistry::class);
        $this->app->singleton(SignInRedirects::class);
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(Sources::class);
        $this->app->singleton(FeatureRegistry::class);
        $this->app->singleton(DemoRegistry::class);
        $this->app->singleton(OwnedDataRegistry::class);
        $this->app->singleton(CompanyCreatedRegistry::class);
        $this->app->singleton(CustomFieldTargets::class);
        $this->app->singleton(NamedKeyRegistry::class);
        $this->app->singleton(ExportRegistry::class);
        $this->app->singleton(FileDisks::class);
        $this->app->singleton(ReservedDomains::class);
        $this->app->singleton(UsageRows::class);
        $this->app->singleton(ActorTypes::class);
        $this->app->bind(InstalledEndpoints::class, fn () => InstalledEndpoints::fromRoutes());
        $this->app->singleton(SignInContinuations::class);
        $this->app->singleton(SignInProviders::class, fn () => (new SignInProviders)->register(new OidcProvider));
        $this->app->singleton(NotificationTargets::class);
        $this->app->singleton(PageAdditions::class);
        $this->app->singleton(PageScripts::class);
        $this->app->singleton(AnalyticsScripts::class);
        // The Vault's modes: the server's key, then any a package registers (App\Vault\Contracts\VaultMode).
        $this->app->singleton(VaultModes::class, fn () => (new VaultModes)->register(new ServerKey));
        $this->app->singleton(CoreVersion::class, fn () => CoreVersion::fromFile(base_path('VERSION')));
        $this->app->extend(MigrateCommand::class, fn ($command, $app) => new Migrate($app['migrator'], $app['events']));
        $this->app->extend(WorkCommand::class, fn ($command, $app) => new QueueWork($app['queue.worker'], $app['cache.store']));
        $this->app->extend(HorizonCommand::class, fn () => new Horizon);
        $this->app->bind(ReleaseSource::class, fn ($app, array $parameters) => ($parameters['tarball'] ?? null) !== null
            ? new TarballRelease(base_path(), $parameters['tarball'])
            : new GitRelease(base_path()));

        $this->app->bind(ActorResolver::class, RequestActor::class);

        // Port 43 WHOIS for domain checks, giving up after 15 seconds.
        $this->app->bind(ILoader::class, fn () => new SocketLoader(15));

        // Port 25 for the mail check, each server's whole conversation within its budget.
        $this->app->bind(SmtpProbe::class, fn () => new StreamSmtpProbe(SmtpCheck::BUDGET));

        // Street maps and geocoding: OpenStreetMap when chosen, else Amazon Location with its private key, else none
        // (the circuit map is the schematic).
        $this->app->bind(MapProvider::class, function ($app) {
            $maps = config('services.location.provider') === 'openstreetmap' ? $app->make(OpenStreetMap::class) : $app->make(AmazonLocation::class);

            return $maps->enabled() ? $maps : new NoMapProvider;
        });
        $this->app->bind(Lifecycle::class, fn ($app) => new Lifecycle($app->make(Tenancy::class)->tenant()));
    }

    public function boot(): void
    {
        // The public demo never sends mail, whatever its .env says.
        if (Demo::active()) {
            config(['mail.default' => 'log']);
        }

        // Until the install is sealed, sessions and cache live on files, so the installer needs no database. The
        // configured session is kept, so the seal can sign the first Admin in on it, and the configured cache store, so
        // the installer knows whether its Redis step is done.
        if (app(InstallWindow::class)->open()) {
            config(['install.configured_session' => ['driver' => config('session.driver'), 'connection' => config('session.connection')]]);
            config(['install.configured_cache' => config('cache.default')]);
            config(['session.driver' => 'file', 'session.connection' => null, 'cache.default' => 'file']);
        }

        Event::subscribe(AuditAuthEvents::class);

        // `->heartbeat()` on schedule lines, through the core's contract, so a monitoring package is optional.
        ScheduleHeartbeats::register();

        // Private broadcast channels; their auth route sits in the signed in tenant group (routes/web.php).
        require base_path('routes/channels.php');

        Passkeys::boot();

        // Model properties travel in Livewire snapshots by public_id, never the integer key.
        Livewire::propertySynthesizer(PublicIdModelSynth::class);
        $this->registerPublicIdFields();
        $this->keepPasswordManagersOut();

        // Livewire's update requests replay these, so a page keeps its session generation check.
        Livewire::addPersistentMiddleware([CheckSessionGeneration::class]);

        FilamentColor::register([
            'primary' => Color::Blue,
            'gray' => Color::Gray,
        ]);

        Carbon::macro('local', function () {
            $tenancy = app(Tenancy::class);

            /** @var Carbon $this */
            return $this->copy()->setTimezone($tenancy->initialized() ? ($tenancy->tenant()->timezone ?: 'UTC') : 'UTC');
        });

        // Livewire's update requests go to /livewire/update, which has no tenant middleware of its own. Re-running
        // ResolveTenant there keeps a component on a tenant host scoped to that tenant. A turned off person, or one
        // signed in to another company, is signed out on Livewire updates too, not only on full page loads.
        Livewire::addPersistentMiddleware([ResolveTenant::class, EnsureUserBelongsToTenant::class]);
        // So do a plan or pause change: an open tab follows them on its next click.
        Livewire::addPersistentMiddleware([EnsureFeature::class, EnsureAccountIsUsable::class]);

        // The verification link must open on the user's tenant host, even when it is sent from sign up on app.
        VerifyEmail::createUrlUsing(fn (User $user) => $user->tenant->route('verification.verify', [
            'token' => LinkToken::for(LinkToken::VERIFY_EMAIL, $user, now()->addMinutes(60)),
        ]));

        // Laravel's stock wording is wrong when an administrator changed the address or sent the reset.
        VerifyEmail::toMailUsing(fn (User $user, string $url) => (new MailMessage)->subject('Confirm your new email address')
            ->greeting(self::greeting($user))
            ->line("Your TekStacks email for {$user->tenant->name} was changed to this address. Confirm it is yours.")
            ->action('Confirm email address', $url)
            ->line('The link expires in 60 minutes.'));

        ResetPassword::toMailUsing(fn (User $notifiable, string $token) => (new MailMessage)
            ->subject('Reset your password')
            ->greeting(self::greeting($notifiable))
            ->line("Someone asked to reset your TekStacks password for {$notifiable->tenant->name}.")
            ->action('Reset password', ResetLink::url($notifiable, $token))
            ->line('The link expires in '.ResetLink::minutes().' minutes. If you did not ask for this, ignore this email; your password stays the same.'));
    }

    private static function greeting(object $notifiable): string
    {
        $first = Str::before(trim((string) ($notifiable->name ?? '')), ' ');

        return $first === '' ? 'Hi' : "Hi {$first}";
    }

    /**
     * A select or filter over a foreign key carries public ids in the browser and integer keys in the database:
     * options are keyed by public_id by the caller, filled state is translated on the way in and saved state on the way
     * out.
     */
    private function registerPublicIdFields(): void
    {
        Select::macro('publicIds', function (string $model): Select {
            /** @var Select $this */
            return $this
                ->formatStateUsing(fn ($state) => is_array($state)
                    ? array_values(array_filter(array_map(fn ($key) => PublicIds::of($model, $key), $state)))
                    : PublicIds::of($model, $state))
                ->dehydrateStateUsing(fn ($state) => is_array($state) ? PublicIds::keys($model, $state) : PublicIds::key($model, $state));
        });

        SelectFilter::macro('publicIds', function (string $model, string $column): SelectFilter {
            /** @var SelectFilter $this */
            return $this->query(function (Builder $query, array $data) use ($model, $column) {
                $values = array_filter((array) ($data['values'] ?? $data['value'] ?? []), filled(...));

                return $values === [] ? $query : $query->whereIn($query->qualifyColumn($column), PublicIds::keys($model, $values));
            });
        });
    }

    /**
     * Form fields hold equipment, ports and records, not the person's own details, so password managers stay out: one
     * filled "Name" on the port form from its vault. Each manager honors its own attribute. Password fields keep
     * autofill, and so does any field that names its own autocomplete.
     */
    private function keepPasswordManagersOut(): void
    {
        $ignore = fn (Field $component): array => ($component instanceof TextInput && $component->isPassword()) || (method_exists($component, 'getAutocomplete') && filled($component->getAutocomplete()))
            ? []
            : ['data-1p-ignore' => 'true', 'data-lpignore' => 'true', 'data-bwignore' => 'true', 'data-form-type' => 'other'];

        foreach ([TextInput::class, Textarea::class, Select::class, TagsInput::class] as $class) {
            $class::configureUsing(fn (Field $component) => $component->extraInputAttributes($ignore, merge: true));
        }
    }
}
