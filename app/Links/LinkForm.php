<?php

namespace App\Links;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\Link;
use App\Models\Location;
use App\Models\Secret;
use App\Models\Service;
use App\Models\Vendor;
use App\Tenancy\Tenancy;
use App\Vault\Vault;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

/**
 * The link form: the address, how to sign in and where the password is, never a password field; notes; and the records
 * it belongs to, chosen by public id.
 */
final class LinkForm
{
    /** Form field => the model its choices are, for the records a link belongs to. */
    private const SUBJECT_FIELDS = ['subject_equipment' => Asset::class, 'subject_locations' => Location::class, 'subject_vendors' => Vendor::class, 'subject_services' => Service::class];

    /** @return list<Component> */
    public static function schema(): array
    {
        $tenant = app(Tenancy::class)->tenant();

        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Cloudflare dashboard'),
                TextInput::make('url')->label('Address')->required()->url()->maxLength(2048)->placeholder('https://dash.cloudflare.com'),
                TextInput::make('category')->maxLength(60)->datalist(fn () => collect(Link::CATEGORIES)->merge(Link::query()->whereNotNull('category')->distinct()->pluck('category'))->unique()->sort()->values()->all())
                    ->placeholder('Admin portals'),
                Toggle::make('every_client')->label('Share with every client')->inline(false)->visible($tenant->managesClients())
                    ->helperText('Such as a portal you use for all of them.'),
            ]),
            Fieldset::make('How to sign in')->columns(3)->schema([
                Select::make('sign_in')->label('Sign in with')->options(Link::SIGN_IN)->placeholder('Not recorded')->live(),
                TextInput::make('username')->maxLength(255)->visible(fn (Get $get) => in_array($get('sign_in'), ['username', 'shared'], true)),
                TextInput::make('sign_in_note')->label(fn (Get $get) => $get('sign_in') === 'sso' ? 'Which account' : 'Note')->maxLength(255)
                    ->placeholder(fn (Get $get) => $get('sign_in') === 'sso' ? 'Entra, blessed account' : null),
            ]),
            Fieldset::make('Where the password is')->columns(2)->schema([
                Select::make('secret_id')->label('A Vault secret')->searchable()->placeholder('None')->visible(Vault::on($tenant))
                    ->options(fn () => Secret::query()->orderBy('label')->limit(500)->pluck('label', 'public_id'))
                    ->publicIds(Secret::class),
                TextInput::make('password_reference')->label(Vault::on($tenant) ? 'Or where it is' : 'Where it is')->maxLength(255)
                    ->placeholder('LastPass: Network / Cloudflare')->helperText('Never the password itself.'),
            ]),
            Textarea::make('notes')->rows(3)->helperText('Markdown.'),
            Fieldset::make('Belongs to')->columns(2)->schema([
                Select::make('subject_equipment')->label('Equipment')->multiple()->searchable()
                    ->options(fn () => Asset::query()->active()->orderBy('asset_tag')->limit(1000)->get()->mapWithKeys(fn (Asset $a) => [$a->public_id => $a->networkName()]))
                    ->publicIds(Asset::class),
                Select::make('subject_locations')->label('Locations')->multiple()->searchable()
                    ->options(fn () => Location::query()->whereNull('archived_at')->orderBy('name')->pluck('name', 'public_id'))->publicIds(Location::class),
                Select::make('subject_vendors')->label('Vendors')->multiple()->searchable()
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class),
                Select::make('subject_services')->label('Services')->multiple()->searchable()->visible($tenant->hasFeature(Feature::Services))
                    ->options(fn () => Service::query()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Service::class),
            ]),
        ];
    }

    /** @return array<string, mixed> what the form edits */
    public static function fill(Link $link): array
    {
        $subjects = $link->subjects()->get();

        return [
            ...$link->only($link->getFillable()),
            'every_client' => $link->isShared(),
            ...collect(self::SUBJECT_FIELDS)->map(fn (string $model) => $subjects->where('subject_type', (new $model)->getMorphClass())->pluck('subject_id')->all())->all(),
        ];
    }

    /**
     * The form's state as Links takes it: the subject choices (integer keys after the form) as models.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function data(array $data): array
    {
        $subjects = collect(self::SUBJECT_FIELDS)->flatMap(fn (string $model, string $field) => array_key_exists($field, $data)
            ? $model::query()->whereKey($data[$field] ?? [])->get()->all() : [])->all();
        $hasSubjects = collect(self::SUBJECT_FIELDS)->keys()->contains(fn (string $field) => array_key_exists($field, $data));

        $kinds = collect(self::SUBJECT_FIELDS)->filter(fn (string $model, string $field) => array_key_exists($field, $data))->map(fn (string $model) => (new $model)->getMorphClass())->values()->all();

        return [...array_diff_key($data, self::SUBJECT_FIELDS), ...($hasSubjects ? ['subjects' => array_values(array_filter($subjects, fn ($m) => $m instanceof Model)), 'subject_kinds' => $kinds] : [])];
    }
}
