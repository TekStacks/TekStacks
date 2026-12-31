<?php

namespace App\Livewire\Assets;

use App\Assets\CustomFields;
use App\Assets\CustomFieldTargets;
use App\Assets\FieldKind;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The custom fields this tenant tracks on equipment, vendors, locations and virtual machines. Needs catalog.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Custom fields')]
class CustomFieldIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return array<string, string> the targets this company may add a field for, plus the one a field already has. */
    private static function appliesTo(?AssetField $field): array
    {
        return app(CustomFieldTargets::class)->offered(app(Tenancy::class)->tenant(), $field?->applies_to);
    }

    /** The kind picked in the form, or null before one is. */
    private static function kind(Get $get): ?FieldKind
    {
        $kind = $get('kind');

        return $kind instanceof FieldKind ? $kind : FieldKind::tryFrom((string) $kind);
    }

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(?AssetField $field = null): array
    {
        $kindFixed = $field === null ? null : CustomFields::kindFixed($field);
        $whose = app(Tenancy::class)->tenant()->managesClients() ? 'the client\'s' : 'your';

        return [
            TextInput::make('label')->required()->maxLength(100)->placeholder('Department, BitLocker key ID, cost center'),
            Select::make('applies_to')->label('Applies to')->options(fn () => self::appliesTo($field))->default('equipment')->required()->selectablePlaceholder(false)->live()
                ->disabled($field !== null)->dehydrated($field === null)
                ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => self::kind($get)?->allowedOn((string) $state) === false && $set('kind', null))
                ->helperText($field ? 'Fixed once created.' : 'Equipment, vendors, locations or virtual machines.'),
            TextInput::make('help')->label('Help text')->maxLength(255)->placeholder('Where to find it, or what format to use')
                ->helperText('Shown under the field on the form.'),
            Select::make('kind')->label('Kind of value')->required()->live()
                ->options(fn (Get $get) => collect(FieldKind::cases())->filter(fn (FieldKind $k) => $k->allowedOn((string) $get('applies_to')))
                    ->mapWithKeys(fn (FieldKind $k) => [$k->value => $k->label()]))
                ->disabled($kindFixed !== null)->dehydrated($kindFixed === null)
                ->helperText($field ? $kindFixed ?? 'Can change until a record has a value for this field.' : "Locations can also have an Employee field, which names one of {$whose} employees."),
            TagsInput::make('options')->label('Choices')->required()
                ->visible(fn (Get $get) => self::kind($get) === FieldKind::Select),
            Select::make('asset_type_ids')->label('Equipment types')->multiple()->placeholder('Every type')
                ->helperText('Leave empty for every type.')
                ->visible(fn (Get $get) => ($get('applies_to') ?? 'equipment') === 'equipment')
                ->options(fn () => AssetType::orderBy('sort')->orderBy('name')->pluck('name', 'public_id'))->publicIds(AssetType::class),
            Toggle::make('required'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AssetField::query()->with('types'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('label')->searchable()->sortable()->description(fn (AssetField $f) => $f->help),
                TextColumn::make('kind')->formatStateUsing(fn (FieldKind $state) => $state->label()),
                TextColumn::make('applies_to')->label('Applies to')->wrap()
                    ->state(fn (AssetField $f) => $f->applies_to === 'equipment' ? CustomFields::typeNames($f->types) : app(CustomFieldTargets::class)->label($f->applies_to))
                    ->description(fn (AssetField $f) => $f->applies_to === 'equipment' ? 'Equipment' : null),
                IconColumn::make('required')->boolean(),
                TextColumn::make('archived_at')->label('Status')->badge()
                    ->state(fn (AssetField $f) => $f->archived_at ? 'Archived' : 'Active')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                Action::make('create')->label('New field')
                    ->schema(self::fields())
                    ->action(function (array $data) {
                        app(CustomFields::class)->save(auth()->user(), null, $data);
                        Notification::make()->title("{$data['label']} added")->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->schema(fn (AssetField $field) => self::fields($field))
                    ->fillForm(fn (AssetField $field) => [...$field->only(['label', 'help', 'applies_to', 'required', 'options']), 'kind' => $field->kind->value,
                        'asset_type_ids' => $field->types->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->modelKeys()])
                    ->action(function (AssetField $field, array $data) {
                        app(CustomFields::class)->save(auth()->user(), $field, $data);
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops appearing on the form. Values already entered are kept and still shown.')
                    ->visible(fn (AssetField $field) => $field->archived_at === null)
                    ->action(fn (AssetField $field) => app(CustomFields::class)->archive(auth()->user(), $field)),
                Action::make('restore')->icon('heroicon-o-arrow-path')
                    ->visible(fn (AssetField $field) => $field->archived_at !== null)
                    ->action(fn (AssetField $field) => app(CustomFields::class)->archive(auth()->user(), $field, false)),
            ]))
            ->emptyStateHeading('No custom fields')
            ->emptyStateDescription('Track anything the built in fields miss, on equipment (every type or the ones you pick), vendors, locations or virtual machines.');
    }

    public function render(): View
    {
        return view('livewire.assets.custom-fields');
    }
}
