<?php

namespace App\Http\Resources;

use App\Changes\TargetKinds;
use App\Models\ChangeTarget;
use Illuminate\Http\Request;

/**
 * What a change touches: a record in TekStacks (`record`, shown only to a reader who may see that kind of record on a
 * plan that has it) or something outside it, named by `label` with a kind.
 *
 * @property ChangeTarget $resource
 */
class ChangeTargetResource extends PublicResource
{
    public const OBJECT = 'change_target';

    public const WITH = ['subject'];

    protected function fields(Request $request): array
    {
        $target = $this->resource;
        $record = TargetKinds::RECORDS[$target->kind] ?? null;

        return [
            'kind' => $target->kind,
            'label' => $target->label,
            'record' => $record === null ? null : $this->whenCan($record['can'], fn () => $this->stub('subject'), $record['feature'] ?? null),
        ];
    }
}
