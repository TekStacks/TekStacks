<?php

namespace App\Livewire\Docs;

use App\Docs\PageTree;
use App\Docs\SavePage;
use App\Filament\Action;
use App\Models\DocPage;
use App\Models\DocSpace;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;

/**
 * Move on a documentation page: pick a space of the page's client and a page there to go under, and SavePage::moveTo does
 * the rest. Shows only to someone with docs.manage, and not on a home page or in an archived space.
 */
class MoveAction
{
    /** @param  Closure(): DocPage  $page */
    public static function make(Action $action, Closure $page): Action
    {
        return $action
            ->visible(fn () => auth()->user()->can('docs.manage') && ! $page()->isHome() && $page()->space->archived_at === null)
            ->modalHeading(fn () => 'Move '.$page()->title)
            ->modalDescription(fn () => $page()->children()->exists()
                ? 'The pages under it move with it. Links to them all keep working.'
                : 'Links to it keep working.')
            ->modalSubmitActionLabel('Move')
            ->fillForm(fn () => ['space' => $page()->space_id, 'parent' => $page()->parent?->archived_at === null ? $page()->parent_id : null])
            ->schema([
                Select::make('space')->label('Space')->searchable()->live()->required()->selectablePlaceholder(false)
                    ->options(fn () => DocSpace::active()->where('organization_id', $page()->organization_id)->inOrder()->pluck('name', 'public_id')->all())->publicIds(DocSpace::class)
                    ->afterStateUpdated(fn (Set $set) => $set('parent', null)),
                Select::make('parent')->label('Under')->placeholder('Top level')->searchable()
                    ->options(function (Get $get) use ($page) {
                        $space = DocSpace::active()->where('public_id', (string) $get('space'))->first();

                        return $space ? PageTree::load($space)->options($page()) : [];
                    })->publicIds(DocPage::class),
            ])
            ->action(function (array $data, SavePage $save) use ($page) {
                $space = DocSpace::findOrFail($data['space']);
                $parent = filled($data['parent'] ?? null) ? DocPage::findOrFail($data['parent']) : null;
                $was = $page()->only(['space_id', 'parent_id']);

                try {
                    $moved = $save->moveTo(auth()->user(), $page(), $space, $parent);
                } catch (ValidationException $e) {
                    // On the window's fields, which are named as the write names them.
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $messages, string $field) => ['mountedActions.0.data.'.$field => $messages])->all());
                }

                if ($moved->only(['space_id', 'parent_id']) === $was) {
                    Notification::make()->title('The page is already there')->info()->send();

                    return;
                }
                Notification::make()->title($parent ? 'Moved under '.$parent->title : 'Moved to the top of '.$space->name)->success()->send();
            });
    }
}
