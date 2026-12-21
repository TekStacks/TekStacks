<?php

namespace App\Licenses;

use App\Models\License;
use App\Models\Software;
use App\Models\Vendor;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/** The software and license forms. */
final class LicenseForm
{
    /** @return list<Component> */
    public static function software(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(255)->placeholder('Microsoft 365, Adobe Acrobat'),
                TextInput::make('publisher')->maxLength(120)->placeholder('Microsoft'),
                Select::make('category')->options(Software::CATEGORIES)->default('other')->required()->selectablePlaceholder(false),
            ]),
            Textarea::make('notes')->rows(2),
        ];
    }

    /** @return list<Component> */
    public static function license(bool $editing = false): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('name')->label('Name')->maxLength(255)->placeholder('Business Premium, 2026 batch')->columnSpan(2),
                Select::make('status')->options(License::STATUSES)->default('active')->required()->selectablePlaceholder(false),
                Select::make('kind')->label('Seats go to')->options(License::KINDS)->default('user')->required()->selectablePlaceholder(false)->live(),
                TextInput::make('seats')->numeric()->integer()->minValue(1)->placeholder('Unlimited')
                    ->visible(fn (Get $get) => $get('kind') !== 'site'),
                Select::make('vendor_id')->label('Bought from')->searchable()->placeholder('Not recorded')
                    ->options(fn () => Vendor::active()->orderBy('name')->pluck('name', 'public_id'))->publicIds(Vendor::class),
                TextInput::make('order_number')->label('Order number')->maxLength(100),
                DatePicker::make('purchased_on')->label('Purchased'),
                Select::make('term')->options(License::TERMS)->placeholder('Not recorded')->live(),
                DatePicker::make('expires_on')->label('Expires or renews')->visible(fn (Get $get) => $get('term') !== 'perpetual'),
                Toggle::make('auto_renew')->label('Renews automatically')->inline(false)->visible(fn (Get $get) => $get('term') !== 'perpetual'),
                TextInput::make('cost')->numeric()->minValue(0)->prefix('$'),
            ]),
            Textarea::make('license_key')->label($editing ? 'Replace the key or account' : 'Key or account')->rows(2)->maxLength(5000)
                ->placeholder($editing ? 'Leave empty to keep the current one' : 'XXXXX-XXXXX-XXXXX, or the account it is tied to')
                ->helperText('Stored encrypted and shown masked until revealed.'),
            Textarea::make('notes')->rows(2),
        ];
    }

    /** Text trimmed, empty to null; seats cleared for site licenses; an empty key on edit keeps the old one. */
    public static function clean(array $data, bool $editing = false): array
    {
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        if (($data['kind'] ?? null) === 'site') {
            $data['seats'] = null;
        }
        if (($data['term'] ?? null) === 'perpetual') {
            $data['expires_on'] = null;
            $data['auto_renew'] = false;
        }
        if ($editing && blank($data['license_key'] ?? null)) {
            unset($data['license_key']);
        }

        return $data;
    }
}
