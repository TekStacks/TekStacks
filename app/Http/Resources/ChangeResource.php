<?php

namespace App\Http\Resources;

use App\Features\Feature;
use App\Models\Change;
use Illuminate\Http\Request;

/**
 * A change, planned or done, for /v1/changes. `requested_by` is an employee, `requested_by_user` names a user who asked,
 * or `requested_by_text` names someone in words. `targets` and `files` appear when included; files only for a reader
 * with files.view on a plan with Files.
 *
 * @property Change $resource
 */
class ChangeResource extends PublicResource
{
    public const OBJECT = 'change';

    public const WITH = ['requestedByEmployee', 'requestedByUser', 'approvedBy', 'doneBy', 'createdBy'];

    public const INCLUDES = ['targets' => ChangeTargetResource::class, 'files' => ChangeFileResource::class];

    protected function fields(Request $request): array
    {
        $change = $this->resource;

        return [
            'title' => $change->title,
            'status' => $change->status,
            'reason' => $change->reason,
            'ticket_url' => $change->ticket_url,
            'description' => $change->description,
            'rollback' => $change->rollback,
            'planned_for' => $this->time($change->planned_for),
            'done_at' => $this->time($change->done_at),
            'approved_at' => $this->time($change->approved_at),
            'requested_by' => $this->stub('requestedByEmployee'),
            'requested_by_user' => $this->person('requestedByUser'),
            'requested_by_text' => $change->requested_by_text,
            'approved_by' => $this->person('approvedBy'),
            'done_by' => $this->person('doneBy'),
            'created_by' => $this->person('createdBy'),
            'targets' => ChangeTargetResource::collection($this->whenLoaded('targets')),
            'files' => $this->whenCan('files.view', fn () => ChangeFileResource::collection($this->whenLoaded('files')), Feature::Files),
        ];
    }
}
