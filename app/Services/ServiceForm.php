<?php

namespace App\Services;

use App\Auth\Actor;
use App\Catalog\Vendors;
use App\Models\DocPage;
use App\Models\Service;
use App\Models\Vendor;
use App\Services\Checks\CheckService;
use App\Services\Checks\Nameservers;
use App\Services\Checks\NoPublishedExpiry;
use App\Services\Checks\Registry\RegistryLookup;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

final class ServiceForm
{
    /**
     * The fields Create and add another carries to the next service: all but the name and those unique to one record,
     * with what the lookup filled, so the next lookup replaces it.
     */
    public const KEPT_FOR_NEXT = [
        'kind', 'dns_host', 'internal', 'vendor_id', 'account_number', 'portal_url', 'cost', 'term', 'quantity', 'purchased_on', 'auto_renew', 'status', 'let_go', 'doc_page_ids',
        'lookup_filled',
    ];

    /**
     * The add and edit form. Related pages offer the active pages of the service's client (the current one when
     * adding), and those $service already links.
     *
     * @return list<Component>
     */
    public static function fields(?Service $service = null): array
    {
        $notDomain = fn (Get $get) => $get('kind') !== 'domain';
        $hasStates = fn (Get $get) => in_array($get('kind'), Service::KINDS_WITH_STATES, true);

        return [
            Grid::make(3)->schema([
                TextInput::make('name')->required()->maxLength(255)->autofocus($service === null)->columnSpan(2)->placeholder('acme.com, *.acme.com wildcard, Microsoft 365')
                    ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::lookUp($get, $set, $service)),
                Select::make('kind')->options(Service::KINDS)->required()->default('domain')->selectablePlaceholder(false)->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::lookUp($get, $set, $service)),
            ]),
            Hidden::make('registrar'),
            Hidden::make('looked_up')->dehydrated(false),
            Hidden::make('lookup_failed')->dehydrated(false),
            Hidden::make('lookup_filled')->dehydrated(false),
            View::make('livewire.services.lookup')->key('lookup')->visible($hasStates)
                ->viewData(fn (Get $get, View $component) => ['message' => $get('looked_up'), 'failed' => (bool) $get('lookup_failed'),
                    'looking' => $get('kind') === 'certificate' ? 'Reading the certificate...' : 'Looking up the domain...',
                    'targets' => collect(['name', 'kind', 'hostnames', 'internal'])->map(fn (string $field) => $component->getContainer()->getStatePath().'.'.$field)->join(',')]),
            Select::make('dns_host')->label('DNS hosted at')->searchable()->searchDebounce(300)->placeholder('Pick a service or type a name')
                ->helperText('Pick a service to link it, or type a name and select it from the list.')
                ->options(fn () => self::dnsServices($service)->mapWithKeys(fn (Service $host) => [$host->public_id => self::dnsLabel($host)])->all())
                ->getSearchResultsUsing(fn (?string $search) => self::dnsChoices($service, (string) $search))
                ->getOptionLabelUsing(fn ($value) => blank($value) ? null : (($host = self::dnsServices($service)->firstWhere('public_id', $value)) ? self::dnsLabel($host) : (string) $value))
                ->visible(fn (Get $get) => $get('kind') === 'domain'),
            Textarea::make('hostnames')->rows(2)->placeholder("acme.com\nwww.acme.com")->helperText('The names it covers, one per line.')
                ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::lookUp($get, $set, $service))
                ->visible(fn (Get $get) => $get('kind') === 'certificate'),
            TextInput::make('issuer')->maxLength(255)->helperText('Read from the hostnames. Type it only for an internal or unreachable certificate.')
                ->visible(fn (Get $get) => $get('kind') === 'certificate'),
            Fieldset::make('Purchased from')->label(fn (Get $get) => $get('kind') === 'domain' ? 'Registrar' : 'Purchased from')->columns(3)->schema([
                Toggle::make('internal')->label('Internal CA')->live()->columnSpanFull()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::lookUp($get, $set, $service))
                    ->helperText('Issued by your own certificate authority, such as AD CS, so it has no vendor.')
                    ->visible(fn (Get $get) => $get('kind') === 'certificate'),
                Select::make('vendor_id')->label('Vendor')->searchable()->live()
                    ->visible(fn (Get $get) => ! ($get('kind') === 'certificate' && $get('internal')))
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class)
                    ->createOptionForm(auth()->user()?->can('catalog.manage') ? [TextInput::make('name')->required()->maxLength(120)
                        ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! Vendor::where('name', trim((string) $value))->exists() || $fail('There is already a vendor with that name.'))] : null)
                    ->createOptionUsing(fn (array $data) => app(Vendors::class)->save(auth()->user(), null, ['name' => $data['name']])->public_id),
                Checkbox::make('add_registrar')->label(fn (Get $get) => 'Add '.$get('registrar').' as a vendor')->columnSpanFull()
                    ->helperText('The registry names this registrar, and it is not one of your vendors yet.')
                    ->visible(fn (Get $get) => $get('kind') === 'domain' && filled($get('registrar')) && blank($get('vendor_id')) && auth()->user()?->can('catalog.manage')),
                TextInput::make('account_number')->label('Account number')->maxLength(100),
                TextInput::make('provider_id')->label('Their service ID')->maxLength(255)->placeholder('ns3012345.ip-51-68-0.eu')
                    ->helperText('What the provider calls it, such as an OVH service name.'),
                TextInput::make('reference')->label('Order or reference')->maxLength(100),
                TextInput::make('portal_url')->label('Managed at')->url()->maxLength(255)->placeholder('https://')->columnSpanFull()
                    ->helperText('The portal where it is managed. Keep the login in your password manager.'),
            ]),
            Grid::make(3)->schema([
                TextInput::make('cost')->numeric()->minValue(0)->prefix('$'),
                Select::make('term')->label('Per')->options(Service::TERMS)->placeholder('Choose')->visible($notDomain),
                TextInput::make('quantity')->integer()->minValue(1)->helperText('Seats or licenses, when it has them.')->visible($notDomain),
                DatePicker::make('purchased_on')->label('Purchased')->visible($notDomain),
                DatePicker::make('expires_on')->label('Expires'),
                Toggle::make('auto_renew')->label('Renews automatically')->inline(false),
            ]),
            Select::make('status')->options(Service::STATUSES)->default('active')->required()->selectablePlaceholder(false)->visible(fn (Get $get) => ! $hasStates($get)),
            Toggle::make('let_go')->label('Let go')->helperText('We dropped it on purpose. It is no longer checked or reminded.')
                ->visible($hasStates),
            Textarea::make('notes')->rows(2),
            Select::make('doc_page_ids')->label('Related documentation')->multiple()->searchable()
                ->options(fn () => DocPage::query()->withoutGlobalScope(OrganizationScope::class)
                    ->where('organization_id', $service?->organization_id ?? app(Tenancy::class)->organization()->getKey())
                    ->where(fn ($q) => $q->active()
                        ->orWhereIn('id', $service?->relatedDocs()->select('doc_pages.id') ?? []))->orderBy('title')->pluck('title', 'public_id'))
                ->publicIds(DocPage::class)
                ->helperText('The pages whoever renews it should read.')
                ->visible(fn () => Services::seesDocs(auth()->user())),
        ];
    }

    /** @return Collection<int, Service> the services a domain's DNS can be hosted at, by name */
    private static function dnsServices(?Service $service): Collection
    {
        return DnsHost::hosts($service)->orderBy('name')->get(['id', 'public_id', 'name', 'kind']);
    }

    private static function dnsLabel(Service $host): string
    {
        return $host->name.' ('.$host->kindLabel().')';
    }

    /**
     * What DNS hosted at offers for $search: the services whose name contains it, then the typed name itself unless a
     * service has that name.
     *
     * @return array<string, string> labels keyed by a service's public id, or by the typed name
     */
    private static function dnsChoices(?Service $service, string $search): array
    {
        $search = trim($search);
        $choices = self::dnsServices($service)->filter(fn (Service $host) => $search === '' || mb_stripos($host->name, $search) !== false)
            ->take(50)->mapWithKeys(fn (Service $host) => [$host->public_id => self::dnsLabel($host)])->all();
        $named = self::dnsServices($service)->contains(fn (Service $host) => mb_strtolower($host->name) === mb_strtolower($search));
        if ($search !== '' && ! $named && ! isset($choices[$search])) {
            $choices[$search] = $search;
        }

        return $choices;
    }

    /**
     * Looks a domain's name up at its registry, or reads what a certificate's hostnames serve. For a domain it fills the
     * expiry, and the vendor when one matches the registrar and none is chosen, the registrar also when the registry
     * publishes no expiry. When DNS hosted at is empty, its nameservers fill it with the one matching service or their
     * provider's name. What an earlier lookup filled is cleared first unless the person has changed it, and an accepted
     * registrar is unticked. A failed lookup says why, writes the cause to the log and leaves the form to be saved.
     */
    private static function lookUp(Get $get, Set $set, ?Service $service): void
    {
        foreach ((array) ($get('lookup_filled') ?? []) as $field => $value) {
            if ($get($field) === $value) {
                $set($field, null);
            }
        }
        $set('lookup_filled', []);
        $set('add_registrar', false);
        $set('registrar', null);
        $set('looked_up', null);
        $set('lookup_failed', false);
        if ($get('kind') === 'certificate') {
            self::readCertificate($get, $set);

            return;
        }
        $domain = $get('kind') === 'domain' ? CheckService::domainName((string) $get('name')) : null;
        if ($domain === null) {
            return;
        }
        $filled = [];
        if (blank($get('dns_host'))) {
            $host = DnsHost::found($service, DnsHost::clean(app(Nameservers::class)->of($domain)));
            if ($host !== null) {
                $set('dns_host', $filled['dns_host'] = $host instanceof Service ? $host->public_id : $host);
                $set('lookup_filled', $filled);
            }
        }

        try {
            $found = app(RegistryLookup::class)->find($domain);
        } catch (Throwable $e) {
            CheckService::log('Domain lookup failed', $e, ['asked' => $domain]);
            $set('lookup_failed', true);
            if (! $e instanceof NoPublishedExpiry) {
                $set('looked_up', $e instanceof RuntimeException ? $e->getMessage() : 'The lookup could not be completed.');

                return;
            }
            $set('looked_up', "Nothing publishes an expiry for {$domain}. Type the date under Expires.");
            $found = ['expires' => null, 'registrar' => $e->registrar];
        }
        if ($found['expires'] !== null) {
            $set('expires_on', $filled['expires_on'] = $found['expires']->toDateString());
        }
        $vendor = self::vendorNamed($found['registrar']);
        $archived = $vendor?->archived_at !== null;
        $set('registrar', $vendor === null ? $found['registrar'] : null);
        if ($found['expires'] !== null) {
            $set('looked_up', $found['registrar'] === null ? 'Registration found' : 'Registered with '.$found['registrar'].($archived ? ', an archived vendor' : ''));
        }
        if ($vendor !== null && ! $archived && blank($get('vendor_id'))) {
            $set('vendor_id', $filled['vendor_id'] = $vendor->public_id);
        }
        $set('lookup_filled', $filled);
    }

    /**
     * Reads what a certificate's hostnames serve and fills its expiry and issuer. An internal certificate, or one with
     * no hostnames, is not read. A failed read says why and leaves the form to be saved with a typed date.
     */
    private static function readCertificate(Get $get, Set $set): void
    {
        $hostnames = (new Service(['hostnames' => $get('hostnames')]))->hostnameList();
        if ($get('internal') || $hostnames === []) {
            return;
        }
        try {
            $found = app(CheckService::class)->served($hostnames, 'Certificate lookup failed', ['kind' => 'certificate']);
        } catch (Throwable $e) {
            CheckService::log('Certificate lookup failed', $e, ['kind' => 'certificate', 'asked' => implode(', ', $hostnames)]);
            $found = ['expires' => null, 'problem' => 'The certificate could not be read.'];
        }
        if ($found['expires'] === null) {
            $set('lookup_failed', true);
            $set('looked_up', $found['problem'].' Type the expiry and issuer.');

            return;
        }
        $filled = ['expires_on' => $found['expires']->toDateString(), 'issuer' => mb_substr($found['issuer'], 0, 255)];
        foreach ($filled as $field => $value) {
            $set($field, $value);
        }
        $set('looked_up', $found['detail'].'. Expires '.$found['expires']->toFormattedDateString().'.'.($found['problem'] ? ' '.$found['problem'] : ''));
        $set('lookup_failed', $found['problem'] !== null);
        $set('lookup_filled', $filled);
    }

    /**
     * The vendor a registrar's name matches, ignoring case, punctuation and endings such as .com, Inc. or LLC; an active
     * one before an archived one.
     */
    public static function vendorNamed(?string $registrar): ?Vendor
    {
        $key = self::nameKey((string) $registrar);

        return $key === '' ? null : Vendor::query()->orderByRaw('archived_at is not null')->get()->first(fn (Vendor $vendor) => self::nameKey($vendor->name) === $key);
    }

    /** A name compared ignoring case, punctuation and endings such as .com, Inc. or LLC. */
    public static function nameKey(string $name): string
    {
        $name = preg_replace('/\.(com|net|org)\b|\b(inc|llc|ltd|limited|corp|corporation|co|company|gmbh|sa|sas|bv|ag|plc|pty|srl)\b/u', '', mb_strtolower($name));

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $name);
    }

    /**
     * The form's data ready to save: when the person accepted the registrar the lookup found, its vendor is chosen,
     * added first through the vendor write class when none matches. An archived vendor is never chosen. DNS hosted at
     * becomes the linked service's key when it names a service, else stays the typed name.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withRegistrar(?Actor $actor, array $data): array
    {
        $registrar = $data['registrar'] ?? null;
        if (($data['add_registrar'] ?? false) && filled($registrar) && blank($data['vendor_id'] ?? null) && ($data['kind'] ?? null) === 'domain') {
            $vendor = self::vendorNamed($registrar) ?? app(Vendors::class)->save($actor, null, ['name' => trim(mb_substr($registrar, 0, 120))]);
            $data['vendor_id'] = $vendor->archived_at === null ? $vendor->getKey() : null;
        }

        if (array_key_exists('dns_host', $data)) {
            $host = blank($data['dns_host']) ? null : Service::query()->withoutGlobalScope(OrganizationScope::class)->where('public_id', (string) $data['dns_host'])->value('id');
            $data['dns_service_id'] = $host;
            $data['dns_host'] = $host === null ? $data['dns_host'] : null;
        }

        return Arr::except($data, ['registrar', 'add_registrar']);
    }

    public static function clean(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }
}
