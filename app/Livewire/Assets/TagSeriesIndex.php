<?php

namespace App\Livewire\Assets;

use App\Assets\TagSeries;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\AssetTagRange;
use App\Models\AssetTagSeries;
use App\Models\User;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Asset tag series for the current organization: numbered by TekStacks, or
 * pre-printed labels bought from a vendor, parts of which can be handed to
 * people. Needs tags.manage.
 */
#[Layout('layouts::tenant')]
#[Title('Tag series')]
class TagSeriesIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** @return list<\Filament\Schemas\Components\Component> */
    private static function fields(?AssetTagSeries $series = null): array
    {
        $example = fn (Get $get) => ($get('prefix') ?? '').str_pad((string) ($get('start_number') ?: 1), (int) ($get('padding') ?: 0), '0', STR_PAD_LEFT).($get('suffix') ?? '');

        return [
            Radio::make('kind')->label('Tags')->required()->live()->default(AssetTagSeries::NUMBERED)
                ->options([
                    AssetTagSeries::NUMBERED => 'Numbered by TekStacks',
                    AssetTagSeries::PREPRINTED => 'Pre-printed labels from a vendor',
                ])
                ->descriptions([
                    AssetTagSeries::NUMBERED => 'TekStacks hands out the next number and prints the label.',
                    AssetTagSeries::PREPRINTED => 'A batch of labels you bought, on rolls or sheets. Scan or type each tag; TekStacks checks it and counts what is left.',
                ])
                ->disabled($series !== null)->dehydrated($series === null),
            TextInput::make('name')->required()->maxLength(100)->placeholder('Main office labels')
                ->rule(fn () => Rule::unique('asset_tag_series', 'name')
                    ->where('organization_id', app(Tenancy::class)->organization()->getKey())
                    ->ignore($series?->getKey())),
            TextInput::make('prefix')->maxLength(30)->live(onBlur: true)->placeholder('IT-'),
            TextInput::make('padding')->label('Digits')->numeric()->minValue(0)->maxValue(12)->default(5)->required()->live(onBlur: true),
            TextInput::make('suffix')->maxLength(30)->live(onBlur: true),
            TextInput::make('start_number')->label('First number')->numeric()->minValue(0)->default(1)->required()->live(onBlur: true)
                ->disabled($series !== null)->dehydrated($series === null)
                ->helperText(fn (Get $get) => 'First tag: '.$example($get)),
            TextInput::make('end_number')->label('Last number')->numeric()->minValue(0)->gte('start_number')
                ->required(fn (Get $get) => ($series?->kind ?? $get('kind')) === AssetTagSeries::PREPRINTED)
                ->helperText(fn (Get $get) => ($series?->kind ?? $get('kind')) === AssetTagSeries::PREPRINTED
                    ? 'The last label in the batch, as printed.'
                    : 'Leave blank for no end.'),
            Select::make('default_for_user_id')->label('Handed to')
                ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id'))->publicIds(User::class)
                ->helperText('The whole series. Their add equipment form suggests it; anyone can still use it.'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AssetTagSeries::query()->with(['defaultFor', 'ranges.user']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()
                    ->description(fn (AssetTagSeries $s) => $s->isPreprinted() ? 'Pre-printed' : 'Numbered by TekStacks'),
                TextColumn::make('next')->label('Next or left')
                    ->state(fn (AssetTagSeries $s) => $s->isPreprinted() ? "{$s->left()} of {$s->size()} left" : $s->preview())
                    ->color(fn (AssetTagSeries $s) => $s->isRunningLow() ? 'warning' : null)
                    ->description(fn (AssetTagSeries $s) => $s->isRunningLow() ? 'Running low' : null),
                TextColumn::make('range')->state(fn (AssetTagSeries $s) => $s->format($s->start_number).' to '.($s->end_number !== null ? $s->format($s->end_number) : 'no end')),
                TextColumn::make('handedTo')->label('Handed to')->placeholder('Anyone')
                    ->state(fn (AssetTagSeries $s) => $s->defaultFor?->name ?? ($s->ranges->isNotEmpty()
                        ? $s->ranges->map(fn (AssetTagRange $r) => $r->user->name.' ('.$r->label().')')->join(', ')
                        : null))
                    ->wrap(),
                TextColumn::make('archived_at')->label('Status')->badge()
                    ->state(fn (AssetTagSeries $s) => $s->archived_at ? 'Archived' : ($s->isUsedUp() ? 'Used up' : 'Active'))
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                Action::make('create')->label('New series')
                    ->visible(fn () => ! app(Tenancy::class)->viewingAllOrganizations())
                    ->schema(self::fields())
                    ->action(function (array $data) {
                        app(TagSeries::class)->save(auth()->user(), null, $data);
                        Notification::make()->title("{$data['name']} created")->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('edit')->icon('heroicon-o-pencil-square')
                    ->schema(fn (AssetTagSeries $series) => self::fields($series))
                    ->fillForm(fn (AssetTagSeries $series) => $series->only(['kind', 'name', 'prefix', 'padding', 'suffix', 'start_number', 'end_number', 'default_for_user_id']))
                    ->action(function (AssetTagSeries $series, array $data) {
                        app(TagSeries::class)->save(auth()->user(), $series, $data);
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('handOut')->label('Give out tags')->icon('heroicon-o-user-group')
                    ->visible(fn (AssetTagSeries $series) => $series->isPreprinted() && $series->archived_at === null)
                    ->modalDescription(fn (AssetTagSeries $series) => "Give out parts of {$series->name} ({$series->format($series->start_number)} to {$series->format($series->end_number)}) to people, a sheet at a time if you like. Their add equipment form shows what they have left; anyone can still use any tag.")
                    ->fillForm(fn (AssetTagSeries $series) => ['ranges' => $series->ranges->map->only(['user_id', 'first_number', 'last_number', 'note'])->all()])
                    ->schema(fn (AssetTagSeries $series) => [
                        Repeater::make('ranges')->label('Given out')->addActionLabel('Give out a range')->columns(4)->defaultItems(0)
                            ->schema([
                                Select::make('user_id')->label('To')->required()
                                    ->options(fn () => User::whereNull('deactivated_at')->orderBy('name')->pluck('name', 'public_id'))->publicIds(User::class),
                                TextInput::make('first_number')->label('First')->numeric()->required()
                                    ->minValue($series->start_number)->maxValue($series->end_number),
                                TextInput::make('last_number')->label('Last')->numeric()->required()->gte('first_number')
                                    ->minValue($series->start_number)->maxValue($series->end_number),
                                TextInput::make('note')->maxLength(100)->placeholder('Sheet 3'),
                            ]),
                    ])
                    ->action(function (AssetTagSeries $series, array $data, Action $action) {
                        try {
                            app(TagSeries::class)->handOut(auth()->user(), $series, array_values($data['ranges'] ?? []));
                        } catch (ValidationException $e) {
                            if (! isset($e->errors()['ranges'])) {
                                throw $e;
                            }
                            Notification::make()->title('Two ranges overlap')->body($e->errors()['ranges'][0])->danger()->send();
                            $action->halt();
                        }

                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('It stops being offered when adding equipment. Tags already used stay on their equipment.')
                    ->visible(fn (AssetTagSeries $series) => $series->archived_at === null)
                    ->action(fn (AssetTagSeries $series) => app(TagSeries::class)->archive(auth()->user(), $series)),
            ]))
            ->emptyStateHeading('No tag series')
            ->emptyStateDescription('Tags can always be typed or scanned by hand. Add a series to have TekStacks number them, or to track a batch of labels you bought.');
    }

    public function render(): View
    {
        return view('livewire.assets.tag-series');
    }
}
