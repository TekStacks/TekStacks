<?php

namespace App\Livewire\Resources;

use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Lookups\Lookups;
use App\Models\Lookup;
use App\Support\RowActions;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Every lookup the company's Resources tools ran, newest first, each opening its saved result. */
#[Layout('layouts::tenant')]
#[Title('Lookup history')]
class LookupHistory extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    private const GONE = 'Someone no longer here';

    /** Filters can arrive in a link, such as a tool's View all. */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Lookup::query()->with('user'))
            ->defaultSort(fn ($query) => $query->latest('created_at')->latest('id'))
            ->recordUrl(fn (Lookup $lookup) => match ($lookup->tool) {
                Lookups::DNS => route('resources.dns', ['lookup' => $lookup]),
                Lookups::WHOIS => route('resources.whois', ['lookup' => $lookup]),
                Lookups::MAIL => route('resources.mail-check', ['lookup' => $lookup]),
                Lookups::IP => route('resources.ip-lookup', ['lookup' => $lookup]),
                default => null,
            })
            ->columns([
                TextColumn::make('target')->label('Domain or address')->searchable()->weight('medium')->wrap()
                    ->formatStateUsing(fn (string $state, Lookup $lookup) => $lookup->selector === null ? $state : "{$state}, DKIM selector {$lookup->selector}")
                    ->description(fn (Lookup $lookup) => new HtmlString('<span class="md:hidden">'.e(implode(' · ', array_filter([
                        self::tool($lookup->tool), $lookup->user->name ?? self::GONE, $lookup->created_at->local()->format('M j, Y g:i A'), $lookup->incomplete ? 'Incomplete' : null,
                    ]))).'</span>')),
                TextColumn::make('tool')->visibleFrom('md')->formatStateUsing(fn (string $state) => self::tool($state)),
                TextColumn::make('user.name')->label('Looked up by')->visibleFrom('md')->placeholder(self::GONE),
                TextColumn::make('created_at')->label('When')->visibleFrom('md')->dateTime('M j, Y g:i A'),
                TextColumn::make('incomplete')->label('Result')->visibleFrom('md')->badge()->color('warning')
                    ->state(fn (Lookup $lookup) => $lookup->incomplete ? 'Incomplete' : null),
            ])
            ->filters([
                SelectFilter::make('tool')->options(Lookups::TOOLS),
            ])
            ->recordActions(RowActions::icons([
                Action::make('remove')->label('Remove')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn () => auth()->user()->can('lookups.remove'))
                    ->requiresConfirmation()->modalHeading(fn (Lookup $lookup) => 'Remove this lookup of '.$lookup->target.'?')
                    ->modalDescription('It is removed from history for good, for everyone in your company. The activity log keeps that you removed it.')
                    ->modalSubmitActionLabel('Remove')
                    ->action(function (Lookup $lookup) {
                        app(Lookups::class)->remove(auth()->user(), $lookup);
                        Notification::make()->title('Lookup removed')->success()->send();
                    }),
            ]))
            ->emptyStateHeading(fn () => $this->narrowed() ? 'Nothing matches' : 'No lookups yet')
            ->emptyStateDescription(fn () => $this->narrowed() ? 'No saved lookup matches this search or filter.' : 'Each lookup a Resources tool runs is saved here.');
    }

    private static function tool(string $tool): string
    {
        return Lookups::TOOLS[$tool] ?? $tool;
    }

    /** Whether a search or the tool filter is narrowing the list. */
    private function narrowed(): bool
    {
        return filled($this->getTableSearch()) || filled($this->getTableFilterState('tool')['value'] ?? null);
    }

    public function render(): View
    {
        return view('livewire.resources.lookup-history');
    }
}
