<?php

namespace App\Catalog;

use App\Assets\TypeSpecs;
use App\Models\AssetType;
use App\Models\DeviceModel;
use App\Models\Manufacturer;
use App\Models\Port;
use App\Tenancy\SharedOrTenantScope;
use App\Tenancy\Tenancy;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;

/** The fields of a device model, for a company adding its own, and a shared library's forms. */
final class DeviceFields
{
    /** @return array<string, string> the built-in types, by key */
    public static function types(): array
    {
        return AssetType::whereNull('tenant_id')->orderBy('sort')->pluck('name', 'key')->all();
    }

    /**
     * A model, part number or other name: letters and digits first, then only what model names use. No links, no
     * addresses.
     */
    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 .+\/()_#-]{0,159}$/';

    /** Most ports a device may list, across all its runs. */
    public const MAX_PORTS = 1024;

    /**
     * Makes a company may pick: those of listed and of the company's own device models and the built-in ones, never
     * another company's private or pending ones; new makes are added by a site admin. With no shared library, those of
     * imported and of the company's own device models, the built-in ones and the makes it added.
     *
     * @return array<string, string>
     */
    public static function makes(): array
    {
        $makes = DeviceModel::query()->where(fn ($q) => $q->where('library_status', DeviceModel::LISTED)->orWhere(fn ($q) => $q->visibleTo()))->distinct()->pluck('make')
            ->merge(app(Library::class)->ownMakes() && app(Tenancy::class)->initialized()
                ? Manufacturer::query()->whereNull('archived_at')->where(fn ($q) => $q->whereNull('key')->orWhere('key', '!=', 'other'))->pluck('name')
                : Manufacturer::withoutGlobalScope(SharedOrTenantScope::class)->whereNull('tenant_id')->where('key', '!=', 'other')->pluck('name'));

        return $makes->unique(fn ($m) => ModelMatch::key($m))->sort(SORT_NATURAL | SORT_FLAG_CASE)->mapWithKeys(fn ($m) => [$m => $m])->all();
    }

    /**
     * The entry's fields. For a company (the Device library) they are as strict as they can be, against abuse: the make
     * is picked from known makes, names follow model name rules, the type is required so make and type can be matched
     * exactly, an optional datasheet link must be https, and numbers stay in real ranges. A shared library adds its own
     * hints: where a missing make comes from, and why a datasheet helps.
     *
     * @return list<Component>
     */
    public static function schema(bool $company = false, bool $adding = false, ?string $makeHint = null, string $datasheetHint = 'The maker\'s page with these details.'): array
    {
        $name = fn (TextInput $input) => $input->regex(self::NAME_PATTERN)
            ->validationMessages(['regex' => 'Use the name as printed on the equipment: letters and digits, with spaces, dots, dashes, slashes, plus, or brackets.']);

        return [
            Grid::make(4)->schema([
                $company
                    ? Select::make('make')->required()->searchable()->options(fn () => self::makes())->in(fn () => array_keys(self::makes()))
                        ->helperText($makeHint)
                    : TextInput::make('make')->required()->maxLength(120),
                $name(TextInput::make('model')->required()->minLength(2)->maxLength(160)),
                $name(TextInput::make('part_number')->maxLength(120)),
                Select::make('type_key')->label('Type')->options(self::types())->placeholder('None')->required($company)->in(fn () => array_keys(self::types()))->live(),
                TextInput::make('u_height')->label('Rack height')->helperText('Empty for equipment that does not go in a rack.')->numeric()->minValue(0)->maxValue(60)->step(0.5)->suffix('U')
                    ->rule(fn () => fn (string $attribute, $value, Closure $fail) => filled($value) && fmod((float) $value * 2, 1) != 0 ? $fail('Rack heights are whole or half units.') : null),
                Select::make('depth')->options(['full' => 'Full depth', 'half' => 'Half depth'])->placeholder('Not recorded')->in(['full', 'half']),
                TextInput::make('poe_budget_w')->label('PoE budget')->integer()->minValue(0)->maxValue(10000)->suffix('W'),
                TextInput::make('typical_draw_w')->label('Typical draw')->integer()->minValue(0)->maxValue(20000)->suffix('W'),
                TextInput::make('max_draw_w')->label('Maximum draw')->integer()->minValue(0)->maxValue(20000)->suffix('W'),
            ]),
            // The type's model-level details (a camera's form factor, power, lenses), shown for the type picked.
            Grid::make(4)->visible(fn ($get) => self::specFields($get('type_key')) !== [])->schema(fn ($get) => collect(self::specFields($get('type_key')))
                ->map(fn (string $label, string $key) => match (true) {
                    isset(TypeSpecs::CHOICES[$key]) => Select::make("specs.{$key}")->label($label)->options(TypeSpecs::CHOICES[$key])->in(array_keys(TypeSpecs::CHOICES[$key])),
                    in_array($key, TypeSpecs::BOOLEANS, true) => Toggle::make("specs.{$key}")->label($label)->inline(false),
                    isset(TypeSpecs::NUMBERS[$key]) => TextInput::make("specs.{$key}")->label($label)->numeric()->minValue(TypeSpecs::NUMBERS[$key][0])->maxValue(TypeSpecs::NUMBERS[$key][1]),
                    default => TextInput::make("specs.{$key}")->label($label)->maxLength(60),
                })->values()->all()),
            TagsInput::make('aliases')->label('Other names')->helperText('Names it is also sold under, as printed. Up to 10.')
                ->nestedRecursiveRules(['regex:'.self::NAME_PATTERN])->rule('array')->rule('max:10'),
            TextInput::make('datasheet_url')->label('Datasheet')->url()->maxLength(500)
                ->rule(fn () => self::datasheetRule())
                ->helperText($datasheetHint),
            Repeater::make('port_runs')->label('Ports')->addActionLabel('Add ports')->reorderable()->defaultItems(0)->maxItems(32)
                ->table([TableColumn::make('How many'), TableColumn::make('Type'), TableColumn::make('Speed'), TableColumn::make('PoE')])
                ->rule(fn () => fn (string $attribute, $value, Closure $fail) => collect($value)->sum(fn ($r) => (int) ($r['count'] ?? 0)) > self::MAX_PORTS
                    ? $fail('A device model lists at most '.self::MAX_PORTS.' ports.') : null)
                ->schema([
                    TextInput::make('count')->integer()->minValue(1)->maxValue(512)->required(),
                    Select::make('kind')->options(Port::KINDS)->required()->selectablePlaceholder(false)->in(array_keys(Port::KINDS)),
                    Select::make('speed')->options(array_combine(Port::SPEEDS, Port::SPEEDS))->in(Port::SPEEDS),
                    Select::make('poe')->options(Port::POE)->placeholder('None')->in(array_keys(Port::POE)),
                ]),
        ];
    }

    /** A datasheet link is the maker's https page, with no user name before its host to disguise where it goes. */
    public static function datasheetRule(): Closure
    {
        return fn (string $attribute, $value, Closure $fail) => filled($value) && (! str_starts_with(strtolower((string) $value), 'https://') || parse_url((string) $value, PHP_URL_USER) !== null)
            ? $fail('Use the maker\'s https page for this device model.') : null;
    }

    /** @return array<string, string> the type's details that belong to a model */
    public static function specFields(?string $typeKey): array
    {
        return array_intersect_key(TypeSpecs::for($typeKey), array_flip(TypeSpecs::MODEL_LEVEL));
    }

    /**
     * Port runs as an entry stores them: count, kind, speed and PoE, in order, empty values as null.
     *
     * @param  ?array<array-key, array<string, mixed>>  $runs
     * @return ?list<array{count: int, kind: string, speed: ?string, poe: ?string}> null when there are none
     */
    public static function portRuns(?array $runs): ?array
    {
        return array_values(array_map(fn (array $r) => ['count' => (int) $r['count'], 'kind' => $r['kind'], 'speed' => ($r['speed'] ?? null) ?: null, 'poe' => ($r['poe'] ?? null) ?: null], $runs ?? [])) ?: null;
    }

    /** The form's values as the entry's columns. @return array<string, mixed> */
    public static function attributes(array $data): array
    {
        return [
            'make' => trim((string) $data['make']), 'model' => trim((string) $data['model']), 'part_number' => ($data['part_number'] ?? null) ?: null,
            'match_key' => ModelMatch::key((string) $data['model']),
            'aliases' => array_values(array_unique(array_filter(array_map(fn ($a) => ModelMatch::key((string) $a), $data['aliases'] ?? [])))),
            'type_key' => ($data['type_key'] ?? null) ?: null, 'u_height' => filled($data['u_height'] ?? null) ? (float) $data['u_height'] : null,
            'full_depth' => match ($data['depth'] ?? null) {
                'full' => true, 'half' => false, default => null
            },
            'poe_budget_w' => filled($data['poe_budget_w'] ?? null) ? (int) $data['poe_budget_w'] : null,
            'max_draw_w' => filled($data['max_draw_w'] ?? null) ? (int) $data['max_draw_w'] : null,
            'typical_draw_w' => filled($data['typical_draw_w'] ?? null) ? (int) $data['typical_draw_w'] : null,
            'datasheet_url' => ($data['datasheet_url'] ?? null) ?: null, 'port_runs' => self::portRuns($data['port_runs'] ?? null),
            'specs' => array_filter(array_intersect_key($data['specs'] ?? [], self::specFields($data['type_key'] ?? null)), fn ($v) => $v !== null && $v !== '') ?: null,
        ];
    }
}
