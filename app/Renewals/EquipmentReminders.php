<?php

namespace App\Renewals;

use App\Models\User;
use App\Writes\Authorize;

/**
 * Warranty and end of life reminders by email, which a person turns on or off for themselves on the Renewals page
 * (RemindEquipment). Needs assets.view, as the page does.
 */
final class EquipmentReminders
{
    public function set(User $actor, bool $on): void
    {
        Authorize::to($actor, 'assets.view');

        $actor->forceFill(['equipment_reminders' => $on])->save();
    }
}
