<?php

namespace App\Livewire\Dashboard;

use App\Assets\Lifecycle;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Models\Asset;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Livewire\Component;

/**
 * Home page: equipment past or nearing end of life, soonest first.
 */
class EndOfLife extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** Runs on every request, so a snapshot saved before the viewer lost access answers nothing. */
    public function boot(): void
    {
        abort_unless(auth()->user()->can('viewAny', Asset::class), 403);
    }

    public function table(Table $table): Table
    {
        $lifecycle = app(Lifecycle::class);

        return $table
            ->query($lifecycle->approaching(Asset::query()->with(['type', 'manufacturer', 'currentCustody'])))
            ->heading(new HtmlString(svg('heroicon-o-clock', 'h-5 w-5 text-blue-500')->toHtml().'Reaching end of life'))
            ->description('Within '.$lifecycle->warningMonths().' months or past it, from the purchase date and the lifetimes in Settings.')
            ->recordUrl(fn (Asset $asset) => route('assets.show', $asset))
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('asset_tag')->label('Tag')->placeholder('Untagged'),
                TextColumn::make('type.name')->label('Type'),
                TextColumn::make('what')->label('Make and model')
                    ->state(fn (Asset $asset) => trim(($asset->manufacturer?->name ?? '').' '.($asset->model ?? '')) ?: null),
                TextColumn::make('currentCustody.employee_snapshot.name')->label('Assigned to')->placeholder('Nobody'),
                TextColumn::make('purchased_at')->label('Purchased')->date(),
                TextColumn::make('end_of_life')->label('End of life')->date()
                    ->description(fn (Asset $asset) => self::when(Carbon::parse($asset->end_of_life))),
                TextColumn::make('due')->label('')->badge()
                    ->state(fn (Asset $asset) => Carbon::parse($asset->end_of_life)->isPast() ? 'Past end of life' : 'Coming up')
                    ->color(fn (string $state) => $state === 'Past end of life' ? 'danger' : 'warning'),
            ])
            ->emptyStateHeading('Nothing reaching end of life')
            ->emptyStateDescription(empty($lifecycle->years())
                ? 'Set how long each type of equipment lasts in Settings, Lifecycle.'
                : 'Nothing is due within the warning window.');
    }

    private static function when(Carbon $date): string
    {
        return $date->isPast() ? $date->diffForHumans(['parts' => 1]) : 'in '.now()->diffForHumans($date, ['parts' => 1, 'syntax' => Carbon::DIFF_ABSOLUTE]);
    }

    public function render(): View
    {
        $lifecycle = app(Lifecycle::class);

        return view('livewire.dashboard.end-of-life', [
            'missing' => $lifecycle->missingPurchaseDate(Asset::query())->count(),
        ]);
    }
}
