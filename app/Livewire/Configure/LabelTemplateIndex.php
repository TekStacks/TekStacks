<?php

namespace App\Livewire\Configure;

use App\Branding\CompanyLogo;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Labels\LabelTemplates;
use App\Models\LabelTemplate;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The company's label templates. Needs tags.manage and the LabelTemplates plan feature. */
#[Layout('layouts::tenant')]
#[Title('Label templates')]
class LabelTemplateIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('name')->required()->maxLength(120)->placeholder('Zebra 1.75 x 0.75'),
                Select::make('size')->label('Size')->options([...LabelTemplate::SIZES, 'custom' => 'Another size'])->required()->live()
                    ->afterStateUpdated(function (Set $set, ?string $state) {
                        if ($state && $state !== 'custom') {
                            [$w, $h] = explode('x', $state);
                            $set('width_in', $w);
                            $set('height_in', $h);
                        }
                    }),
                TextInput::make('width_in')->label('Width')->suffix('in')->numeric()->minValue(0.5)->maxValue(4)->required()->visible(fn (Get $get) => $get('size') === 'custom'),
                TextInput::make('height_in')->label('Height')->suffix('in')->numeric()->minValue(0.4)->maxValue(4)->required()->visible(fn (Get $get) => $get('size') === 'custom'),
                Select::make('dpi')->label('Printer resolution')->options(LabelTemplate::DPIS)->default(300)->required()->selectablePlaceholder(false)
                    ->helperText('For ZPL. The Zebra ZD421t is 300 dpi.'),
                Select::make('code')->label('Code')->options(LabelTemplate::CODES)->default('qr')->required()->selectablePlaceholder(false)
                    ->helperText('Every USB scanner reads a barcode; phones read a QR code, which opens the equipment.'),
            ]),
            CheckboxList::make('lines')->label('Lines, besides the tag')->options(LabelTemplate::LINES)->columns(2)->live()
                // The logo line prints the company's logo; without one there is nothing to print, which looked like a broken preview.
                ->helperText(fn (Get $get) => in_array('logo', $get('lines') ?? [], true) && ! CompanyLogo::path(app(Tenancy::class)->tenant())
                    ? new HtmlString('No logo yet: upload one in <a class="underline" href="'.e(route('settings')).'">Settings, General</a>, and it appears on these labels.') : null),
            TextInput::make('free_text')->label('Your own text')->maxLength(120)->placeholder('IT help desk: 555-0100')
                ->visible(fn (Get $get) => in_array('free_text', $get('lines') ?? [], true)),
            Toggle::make('is_default')->label('Use by default'),
        ];
    }

    private static function formState(LabelTemplate $template): array
    {
        $key = rtrim(rtrim(number_format($template->width_in, 2), '0'), '.').'x'.rtrim(rtrim(number_format($template->height_in, 2), '0'), '.');

        return [...$template->only(['name', 'width_in', 'height_in', 'dpi', 'code', 'lines', 'free_text', 'is_default']),
            'size' => array_key_exists($key, LabelTemplate::SIZES) ? $key : 'custom'];
    }

    /** The form leaves out what it hides: a hidden own text is cleared, as unchecking its line does. */
    private static function save(?LabelTemplate $template, array $data): void
    {
        app(LabelTemplates::class)->save(auth()->user(), $template, [...$data, 'free_text' => $data['free_text'] ?? null]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(LabelTemplate::query())
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->weight('medium')->description(fn (LabelTemplate $t) => $t->sizeLabel().' · '.LabelTemplate::DPIS[$t->dpi]),
                TextColumn::make('code')->formatStateUsing(fn (string $state) => LabelTemplate::CODES[$state] ?? $state),
                TextColumn::make('lines')->label('Prints')->state(fn (LabelTemplate $t) => collect(['Tag', ...array_map(fn ($l) => LabelTemplate::LINES[$l] ?? $l, $t->lines ?? [])])->join(', ')),
                IconColumn::make('is_default')->label('Default')->boolean(),
            ])
            ->headerActions([
                Action::make('create')->label('Add template')->modalWidth('2xl')
                    ->schema(self::fields())
                    ->fillForm(['size' => '1.75x0.75', 'width_in' => 1.75, 'height_in' => 0.75, 'dpi' => 300, 'code' => 'qr', 'lines' => ['owner', 'managed_by']])
                    ->action(function (array $data) {
                        self::save(null, $data);
                        Notification::make()->title('Template added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('preview')->icon('heroicon-o-eye')->url(fn (LabelTemplate $t) => route('configure.labels.preview', $t), shouldOpenInNewTab: true),
                Action::make('edit')->icon('heroicon-o-pencil-square')->modalWidth('2xl')
                    ->schema(self::fields())
                    ->fillForm(fn (LabelTemplate $t) => self::formState($t))
                    ->action(fn (LabelTemplate $t, array $data) => self::save($t, $data)),
                Action::make('delete')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()->modalDescription('Labels already printed are not affected.')
                    ->action(fn (LabelTemplate $t) => app(LabelTemplates::class)->delete(auth()->user(), $t)),
            ]))
            ->emptyStateHeading('No templates yet')
            ->emptyStateDescription('Until you add one, labels are the standard 2.25 x 1.25 inch label: a QR code, the asset tag and your company\'s name.');
    }

    public function render(): View
    {
        return view('livewire.configure.label-templates');
    }
}
