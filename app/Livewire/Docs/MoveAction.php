<?php

namespace App\Livewire\Docs;

use App\Docs\Folders;
use App\Docs\SavePage;
use App\Filament\Action;
use App\Models\DocFolder;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The Move action on a documentation page and on a folder: pick a folder of the same client, or the top
 * level, and the write class does the rest. Options are keyed by public id; a refusal shows on the field.
 */
class MoveAction
{
    /** Moves the top page $page returns, with its subpages. Hidden on a subpage, which follows its top page. */
    public static function page(Action $action, Closure $page): Action
    {
        return $action
            ->visible(fn (array $arguments) => auth()->user()->can('docs.manage') && ($found = $page($arguments)) !== null && $found->parent_id === null)
            ->modalHeading(fn (array $arguments) => 'Move '.$page($arguments)?->title)
            ->fillForm(fn (array $arguments) => ['folder' => $page($arguments)?->folder_id])
            ->schema(fn (array $arguments) => [self::field($page($arguments)?->organization_id)])
            ->modalSubmitActionLabel('Move')
            ->action(function (array $data, array $arguments, SavePage $save) use ($page) {
                $target = self::target($data);
                self::onField(fn () => $save->move(auth()->user(), $page($arguments) ?? abort(404), $target));
                self::moved($target);
            });
    }

    /** Moves $folder, with everything inside it. Its own folders and itself are not offered. */
    public static function folder(Action $action, Closure $folder): Action
    {
        return $action
            ->visible(fn () => auth()->user()->can('docs.manage'))
            ->modalHeading('Move this folder')
            ->fillForm(fn () => ['folder' => $folder()->parent_id])
            ->schema(fn () => [self::field($folder()->organization_id, $folder())])
            ->modalSubmitActionLabel('Move')
            ->action(function (array $data, Folders $folders) use ($folder) {
                $target = self::target($data);
                self::onField(fn () => $folders->move(auth()->user(), $folder(), $target));
                self::moved($target);
            });
    }

    private static function field(?int $organizationId, ?DocFolder $except = null): Select
    {
        return Select::make('folder')->label('Move to')->placeholder('Top level')
            ->options(fn () => DocFolder::options($organizationId, $except))->publicIds(DocFolder::class);
    }

    private static function target(array $data): ?DocFolder
    {
        return filled($data['folder'] ?? null) ? DocFolder::findOrFail($data['folder']) : null;
    }

    private static function moved(?DocFolder $target): void
    {
        Notification::make()->title($target ? 'Moved to '.$target->name : 'Moved to the top level')->success()->send();
    }

    /** Shows a write's refusal on the folder field, as the modal's error. */
    private static function onField(callable $write): void
    {
        try {
            $write();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['mountedActions.0.data.folder' => collect($e->errors())->flatten()->all()]);
        }
    }
}
