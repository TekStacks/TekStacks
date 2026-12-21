<?php

namespace App\Livewire\Links;

use App\Assets\TypeSpecs;
use App\Filament\Action;
use App\Filament\Concerns\InteractsWithPublicIdTable;
use App\Links\LinkForm;
use App\Links\Links;
use App\Models\Asset;
use App\Models\Link;
use App\Models\LinkStar;
use App\Support\RowActions;
use App\Tenancy\Tenancy;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The company's links: every important address with how to sign in and where the password
 * is, searchable and by category, each person's stars, and below them every equipment management address, shown from
 * the equipment rather than copied. On every plan; anyone signed in sees them, links.manage adds and edits.
 */
#[Layout('layouts::tenant')]
#[Title('Links')]
class LinkIndex extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithPublicIdTable;
    use InteractsWithSchemas;

    /** A search can arrive in a link, such as from the global search. */
    #[Url]
    public $tableSearch = '';

    private function canManage(): bool
    {
        return auth()->user()->can('links.manage');
    }

    /** @return list<string> */
    private function starred(): array
    {
        return LinkStar::where('user_id', auth()->id())->pluck('link_id')->all();
    }

    public function table(Table $table): Table
    {
        $starred = $this->starred();

        return $table
            ->query(Link::query()->with(['secret', 'subjects.subject', 'organization']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(['name', 'url', 'category', 'notes', 'username', 'sign_in_note', 'password_reference'])->sortable()
                    ->formatStateUsing(fn (Link $link) => new HtmlString(view('components.links.name', ['link' => $link, 'starred' => in_array($link->getKey(), $starred, true)])->render()))
                    ->description(fn (Link $link) => $link->host()),
                TextColumn::make('category')->placeholder('')->sortable(),
                TextColumn::make('sign_in')->label('How to sign in')->placeholder('')->wrap()
                    ->state(fn (Link $link) => $link->signInLine())
                    ->description(fn (Link $link) => ($line = $link->passwordLine()) ? 'Password: '.$line : null),
                TextColumn::make('notes')->placeholder('')->wrap()->limit(160)->toggleable()
                    ->formatStateUsing(fn (Link $link) => trim(preg_replace('/[#*_`>\[\]]+/', '', (string) $link->notes))),
                TextColumn::make('belongs')->label('Belongs to')->placeholder('')->wrap()
                    ->state(fn (Link $link) => $link->subjects->map(fn ($s) => $s->subject ? Links::subjectName($s->subject) : null)->filter()->join(', ') ?: null)
                    ->description(fn (Link $link) => $link->isShared() && app(Tenancy::class)->tenant()->managesClients() ? 'Every client' : null),
            ])
            ->filters([
                SelectFilter::make('category')->options(fn () => Link::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category', 'category')),
                TernaryFilter::make('starred')->label('Starred by you')->placeholder('All')->trueLabel('Starred')->falseLabel('Not starred')
                    ->queries(true: fn (Builder $query) => $query->whereIn('links.id', LinkStar::where('user_id', auth()->id())->select('link_id')),
                        false: fn (Builder $query) => $query->whereNotIn('links.id', LinkStar::where('user_id', auth()->id())->select('link_id')), blank: fn (Builder $query) => $query),
                TernaryFilter::make('archived')->label('Archived')->placeholder('Current only')->trueLabel('Archived only')->falseLabel('All')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('archived_at'), false: fn (Builder $query) => $query, blank: fn (Builder $query) => $query->whereNull('archived_at')),
            ])
            ->headerActions([
                Action::make('create')->label('Add link')->modalWidth('3xl')
                    ->visible(fn () => $this->canManage())
                    ->schema(LinkForm::schema())
                    ->action(function (array $data) {
                        $link = app(Links::class)->add(auth()->user(), LinkForm::data($data));
                        $this->dispatch('links-changed');
                        Notification::make()->title($link->name.' added')->success()->send();
                    }),
            ])
            ->recordActions(RowActions::icons([
                Action::make('star')->label(fn (Link $link) => in_array($link->getKey(), $this->starred(), true) ? 'Unstar' : 'Star for your dashboard')
                    ->icon(fn (Link $link) => in_array($link->getKey(), $this->starred(), true) ? 'heroicon-s-star' : 'heroicon-o-star')
                    ->color(fn (Link $link) => in_array($link->getKey(), $this->starred(), true) ? 'warning' : 'gray')
                    ->action(function (Link $link) {
                        app(Links::class)->star(auth()->user(), $link, ! in_array($link->getKey(), $this->starred(), true));
                        $this->dispatch('links-changed');
                    }),
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('3xl')->visible(fn () => $this->canManage())
                    ->schema(LinkForm::schema())
                    ->fillForm(fn (Link $link) => LinkForm::fill($link))
                    ->action(function (Link $link, array $data) {
                        app(Links::class)->save(auth()->user(), $link, LinkForm::data($data));
                        $this->dispatch('links-changed');
                        Notification::make()->title('Saved')->success()->send();
                    }),
                Action::make('archive')->label(fn (Link $link) => $link->isArchived() ? 'Unarchive' : 'Archive')
                    ->icon(fn (Link $link) => $link->isArchived() ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-archive-box')
                    ->visible(fn () => $this->canManage())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Link $link) => ($link->isArchived() ? 'Unarchive ' : 'Archive ').$link->name.'?')
                    ->modalDescription(fn (Link $link) => $link->isArchived() ? 'It shows in the list again.' : 'It leaves the list and the records it belongs to. Nothing is deleted.')
                    ->action(function (Link $link) {
                        app(Links::class)->archive(auth()->user(), $link, ! $link->isArchived());
                        $this->dispatch('links-changed');
                    }),
            ]))
            ->emptyStateHeading('No links yet')
            ->emptyStateDescription('Add the addresses your team opens every day: admin portals, vendor sites, dashboards. Say how to sign in and where the password is, never the password.');
    }

    public function render(): View
    {
        // Every equipment management address, from the equipment itself: nothing is copied.
        $consoles = auth()->user()->can('assets.view')
            ? Asset::query()->active()->whereNotNull('specs->management_url')->where('specs->management_url', '!=', '')->with(['type', 'location'])->orderBy('asset_tag')->limit(500)->get()
                ->filter(fn (Asset $a) => preg_match('#^https?://#i', (string) ($a->specs[TypeSpecs::URLS[0]] ?? '')) === 1)
            : collect();

        return view('livewire.links.index', ['consoles' => $consoles]);
    }
}
