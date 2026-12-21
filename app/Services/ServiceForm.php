<?php

namespace App\Services;

use App\Catalog\Vendors;
use App\Models\DocPage;
use App\Models\Service;
use App\Models\Vendor;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

final class ServiceForm
{
    /**
     * The add and edit form. Related pages offer the active pages of the service's client (the current one when
     * adding), and those $service already links.
     *
     * @return list<Component>
     */
    public static function fields(?Service $service = null): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('name')->required()->maxLength(255)->columnSpan(2)->placeholder('acme.com, *.acme.com wildcard, Microsoft 365'),
                Select::make('kind')->options(Service::KINDS)->required()->default('domain')->selectablePlaceholder(false)->live(),
            ]),
            TextInput::make('dns_host')->label('DNS hosted at')->maxLength(255)->placeholder('Cloudflare')
                ->visible(fn (Get $get) => $get('kind') === 'domain'),
            Textarea::make('hostnames')->rows(2)->placeholder("acme.com\nwww.acme.com")->helperText('The names it covers, one per line.')
                ->visible(fn (Get $get) => $get('kind') === 'certificate'),
            Fieldset::make('Purchased from')->columns(3)->schema([
                Toggle::make('internal')->label('Internal CA')->live()->columnSpanFull()
                    ->helperText('Issued by your own certificate authority, such as AD CS, so it has no vendor.')
                    ->visible(fn (Get $get) => $get('kind') === 'certificate'),
                Select::make('vendor_id')->label('Vendor')->searchable()
                    ->visible(fn (Get $get) => ! ($get('kind') === 'certificate' && $get('internal')))
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class)
                    ->createOptionForm(auth()->user()?->can('catalog.manage') ? [TextInput::make('name')->required()->maxLength(120)
                        ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! Vendor::where('name', trim((string) $value))->exists() || $fail('There is already a vendor with that name.'))] : null)
                    ->createOptionUsing(fn (array $data) => app(Vendors::class)->save(auth()->user(), null, ['name' => $data['name']])->public_id),
                TextInput::make('account_number')->label('Account number')->maxLength(100),
                TextInput::make('provider_id')->label('Their service ID')->maxLength(255)->placeholder('ns3012345.ip-51-68-0.eu')
                    ->helperText('What the provider calls it, such as an OVH service name.'),
                TextInput::make('reference')->label('Order or reference')->maxLength(100),
                TextInput::make('portal_url')->label('Managed at')->url()->maxLength(255)->placeholder('https://')->columnSpanFull()
                    ->helperText('The portal where it is managed. Keep the login in your password manager.'),
            ]),
            Grid::make(3)->schema([
                TextInput::make('cost')->numeric()->minValue(0)->prefix('$'),
                Select::make('term')->label('Per')->options(Service::TERMS)->placeholder('Choose'),
                TextInput::make('quantity')->integer()->minValue(1)->helperText('Seats or licenses, when it has them.'),
                DatePicker::make('purchased_on')->label('Purchased'),
                DatePicker::make('expires_on')->label('Expires'),
                Toggle::make('auto_renew')->label('Renews automatically')->inline(false),
            ]),
            Select::make('status')->options(Service::STATUSES)->default('active')->required()->selectablePlaceholder(false),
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

    public static function clean(array $data): array
    {
        return array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
    }
}
