<?php

namespace App\Filament;

use Filament\Actions\Action as FilamentAction;
use Illuminate\Database\Eloquent\Model;

/**
 * Filament's Action, keyed by the record's public_id, and drawn only when visible. Filament writes the record key into
 * every action's wire:click, and reads it with getKey() rather than the route key, so without this each row action
 * would print the integer id. Pages use this class, never Filament's, and tables use InteractsWithPublicIdTable to read
 * the key back.
 *
 * @api
 */
class Action extends FilamentAction
{
    public function resolveRecordKey(Model|array $record): ?string
    {
        if ($record instanceof Model && $record->getRouteKeyName() !== $record->getKeyName()) {
            return filled($key = $record->getRouteKey()) ? (string) $key : null;
        }

        return parent::resolveRecordKey($record);
    }

    /**
     * A modal footer action is disabled whenever an action it sits under is. Filament checks only the last action in a
     * mounted chain, and the chain is set by the browser, so a hidden parent would not stop its children being called
     * directly.
     */
    public function isDisabled(): bool
    {
        return parent::isDisabled() || ($this->getParentAction()?->isDisabled() ?? false);
    }

    /**
     * A hidden action renders nothing. Filament's toHtml() draws the button whatever visible() says, so a page action
     * written as {{ $this->assignAction }} would show to people who cannot use it. Tables already skip hidden actions.
     */
    public function toHtml(): string
    {
        return $this->isHidden() ? '' : parent::toHtml();
    }
}
