<?php

namespace App\Http\Resources;

use App\Models\Task;
use Illuminate\Http\Request;

/**
 * A task, for /v1/tasks, optionally about a piece of equipment (`subject`).
 *
 * @property Task $resource
 */
class TaskResource extends PublicResource
{
    public const OBJECT = 'task';

    public const WITH = ['subject', 'assignee', 'createdBy', 'completedBy'];

    protected function fields(Request $request): array
    {
        $task = $this->resource;

        return [
            'title' => $task->title,
            'notes' => $task->notes,
            'due_on' => $this->date($task->due_on),
            'subject' => $this->stub('subject'),
            'assigned_to' => $this->person('assignee'),
            'created_by' => $this->person('createdBy'),
            'completed_at' => $this->time($task->completed_at),
            'completed_by' => $this->person('completedBy'),
        ];
    }
}
