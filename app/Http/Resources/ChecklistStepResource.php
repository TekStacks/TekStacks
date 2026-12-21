<?php

namespace App\Http\Resources;

use App\Models\ChecklistItem;
use Illuminate\Http\Request;

/**
 * One step of a checklist, for /v1/checklists/{chk}/steps. `does` is what ticking it records (a wipe) or what ticks it
 * (disposal); `equipment` the piece it is about, for a step collecting equipment.
 *
 * @property ChecklistItem $resource
 */
class ChecklistStepResource extends PublicResource
{
    public const OBJECT = 'checklist_step';

    public const WITH = ['checklist', 'asset', 'doneBy'];

    protected function fields(Request $request): array
    {
        $step = $this->resource;

        return [
            'checklist' => $this->stub('checklist'),
            'position' => $step->position,
            'title' => $step->title,
            'details' => $step->details,
            'equipment' => $this->stub('asset'),
            'does' => $step->does,
            'done_at' => $this->time($step->done_at),
            'done_by' => $this->person('doneBy'),
        ];
    }
}
