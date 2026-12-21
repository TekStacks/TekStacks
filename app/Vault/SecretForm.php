<?php

namespace App\Vault;

use App\Models\Secret;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/** Secret parts are never filled back in: editing leaves them blank, and blank keeps what is stored. */
final class SecretForm
{
    private const MULTILINE = ['key_pair', 'certificate', 'note'];

    /** @return list<mixed> */
    public static function schema(bool $editing = false): array
    {
        $keep = $editing ? 'Leave blank to keep what is stored.' : null;

        return [
            Grid::make(2)->schema([
                Select::make('kind')->label('Kind')->required()->live()->selectablePlaceholder(false)->default('password')
                    ->options(collect(Secret::KINDS)->map(fn ($k) => $k[0])->all())->disabled($editing)->dehydrated(! $editing),
                TextInput::make('label')->label('Label')->required()->maxLength(255)->placeholder('BIOS password, local admin, enable secret'),
                TextInput::make('username')->label('Username')->maxLength(255)
                    ->visible(fn (Get $get) => in_array($get('kind'), ['password', 'token'], true)),
            ]),
            TextInput::make('part_value')->label(fn (Get $get) => Secret::KINDS[$get('kind') ?? 'password'][1]['value'])
                ->password()->revealable()->required(! $editing)->maxLength(4096)->helperText($keep)
                ->visible(fn (Get $get) => ! in_array($get('kind'), self::MULTILINE, true)),
            Textarea::make('part_value_text')->label(fn (Get $get) => Secret::KINDS[$get('kind') ?? 'note'][1]['value'])
                ->rows(6)->required(! $editing)->maxLength(65535)->helperText($keep)->extraInputAttributes(['class' => 'font-mono', 'autocomplete' => 'off', 'spellcheck' => 'false'])
                ->visible(fn (Get $get) => in_array($get('kind'), self::MULTILINE, true)),
            TextInput::make('part_passphrase')->label('Passphrase')->password()->revealable()->maxLength(1024)->helperText($editing ? 'Leave blank to keep what is stored.' : 'If the private key has one.')
                ->visible(fn (Get $get) => in_array($get('kind'), ['key_pair', 'certificate'], true)),
            Textarea::make('public_part')->label(fn (Get $get) => Secret::KINDS[$get('kind') ?? 'key_pair'][2] ?? 'Public part')->rows(4)->maxLength(65535)
                ->helperText('Not secret: shown to anyone who can see secrets, without Show.')->extraInputAttributes(['class' => 'font-mono', 'spellcheck' => 'false'])
                ->visible(fn (Get $get) => in_array($get('kind'), ['key_pair', 'certificate'], true)),
            Grid::make(2)->schema([
                DatePicker::make('expires_on')->label('Expires')->visible(fn (Get $get) => in_array($get('kind'), ['token', 'certificate'], true)),
            ]),
            Textarea::make('note')->label('Notes')->rows(2)->maxLength(2000)->helperText('Not secret: where it is used, who to ask. Keep secret text in the secret itself.'),
        ];
    }

    /** @param array<string, mixed> $data  @return array<string, mixed> */
    public static function attributes(array $data): array
    {
        return collect($data)->only(['kind', 'label', 'username', 'public_part', 'note', 'expires_on'])
            ->map(fn ($v) => $v === '' ? null : $v)->all();
    }

    /**
     * The secret parts typed, or null when none were (editing keeps what is stored).
     *
     * @return array<string, string>|null
     */
    public static function parts(array $data): ?array
    {
        $value = ($data['part_value'] ?? null) ?: ($data['part_value_text'] ?? null);
        $parts = array_filter(['value' => $value, 'passphrase' => $data['part_passphrase'] ?? null], fn ($v) => $v !== null && $v !== '');

        return $parts === [] ? null : $parts;
    }

    /** @return array<string, mixed> */
    public static function fill(Secret $secret): array
    {
        return [...$secret->only(['kind', 'label', 'username', 'public_part', 'note']), 'expires_on' => $secret->expires_on?->toDateString()];
    }
}
