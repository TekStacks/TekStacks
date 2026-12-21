<?php

namespace App\Http\Resources;

use App\Models\ChecklistTemplate;
use Illuminate\Http\Request;

/**
 * A checklist template, for /v1/checklist-templates, so a checklist can be started from it, with its ordered steps.
 * `client` is null for a template every client uses.
 *
 * @property ChecklistTemplate $resource
 */
class ChecklistTemplateResource extends PublicResource
{
    public const OBJECT = 'checklist_template';

    public const WITH = ['organization'];

    protected function fields(Request $request): array
    {
        $template = $this->resource;

        return [
            'client' => $this->stub('organization'),
            'name' => $template->name,
            'description' => $template->description,
            'applies_to' => $template->applies_to,
            'collects_equipment' => (bool) $template->collect_equipment,
            'steps' => array_map(fn (array $step) => ['title' => $step['title'] ?? null, 'details' => $step['details'] ?? null, 'does' => $step['does'] ?? null],
                array_values($template->steps ?? [])),
            'sort' => (int) $template->sort,
            'archived_at' => $this->time($template->archived_at),
        ];
    }
}
