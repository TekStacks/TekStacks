<?php

namespace App\Http\Resources;

use App\Models\Checklist;
use Illuminate\Http\Request;

/**
 * A checklist started for an employee or a piece of equipment, for /v1/checklists, with its steps. `state` is open,
 * done or cancelled.
 *
 * @property Checklist $resource
 */
class ChecklistResource extends PublicResource
{
    public const OBJECT = 'checklist';

    public const WITH = ['template', 'subject', 'assignee', 'starter', 'startedByToken', 'items.asset', 'items.checklist', 'items.doneBy'];

    protected function fields(Request $request): array
    {
        $checklist = $this->resource;

        return [
            'name' => $checklist->name,
            'template' => $this->stub('template'),
            'subject' => $this->stub('subject'),
            'state' => $checklist->state(),
            'due_on' => $this->date($checklist->due_on),
            'assigned_to' => $this->person('assignee'),
            'started_by' => $this->person('starter') ?? $this->related('startedByToken')?->label(),
            'completed_at' => $this->time($checklist->completed_at),
            'cancelled_at' => $this->time($checklist->cancelled_at),
            'steps' => ChecklistStepResource::collection($this->related('items')),
        ];
    }
}
