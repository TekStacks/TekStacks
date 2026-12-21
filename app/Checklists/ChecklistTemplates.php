<?php

namespace App\Checklists;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\ChecklistTemplate;
use App\Models\Organization;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The company's checklist templates: add, edit, copy, archive, restore and order. Each needs checklists.templates and
 * the plan's checklists. Checklists already started keep their steps.
 */
final class ChecklistTemplates
{
    private const FIELDS = ['name', 'description', 'applies_to', 'collect_equipment', 'steps', 'organization_id'];

    /**
     * @param  array<string, mixed>  $data  steps a list of title, details and (for equipment) does; organization_id an
     *                                      integer key, kept only when the company manages clients
     */
    public function save(?Actor $actor, ?ChecklistTemplate $template, array $data): ChecklistTemplate
    {
        $this->authorize($actor);

        $data = Arr::only($data, self::FIELDS);
        if ($template !== null) {
            $data = [...$template->only(self::FIELDS), ...$data];
        }
        $data['applies_to'] ??= 'employee';
        Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'applies_to' => ['required', Rule::in(array_keys(ChecklistTemplate::APPLIES_TO))],
            'description' => ['nullable', 'string', 'max:1000'],
            'collect_equipment' => ['nullable', 'boolean'],
            'organization_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Organization::whereKey($value)->exists() || $fail('Pick one of the listed clients.')],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.title' => ['required', 'string', 'max:255'],
            'steps.*.details' => ['nullable', 'string', 'max:2000'],
            'steps.*.does' => ['nullable', Rule::in(array_keys(ChecklistTemplate::STEP_EFFECTS))],
        ], [], ['steps.*.title' => 'step', 'steps.*.details' => 'how, or where', 'organization_id' => 'client'])->validate();
        $data = $this->clean($data);

        if ($template !== null) {
            $template->update($data);

            return $template;
        }

        return ChecklistTemplate::create([...$data, 'sort' => (int) ChecklistTemplate::max('sort') + 1]);
    }

    public function copy(?Actor $actor, ChecklistTemplate $template): ChecklistTemplate
    {
        $this->authorize($actor);

        $copy = $template->replicate(['public_id', 'archived_at']);
        $copy->name = $template->name.' (copy)';
        $copy->sort = (int) ChecklistTemplate::max('sort') + 1;
        $copy->save();

        return $copy;
    }

    /**
     * Puts the templates given in this order, first to last. Not audited.
     *
     * @param  iterable<ChecklistTemplate>  $templates
     */
    public function reorder(?Actor $actor, iterable $templates): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($templates) {
            foreach (array_values([...$templates]) as $i => $template) {
                ChecklistTemplate::whereKey($template->getKey())->update(['sort' => $i + 1]);
            }
        });
    }

    /** Archived, it stops being offered. Checklists started from it are kept. */
    public function archive(?Actor $actor, ChecklistTemplate $template, bool $archived = true): void
    {
        $this->authorize($actor);

        $template->forceFill(['archived_at' => $archived ? now() : null])->save();
    }

    private function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'checklists.templates', Feature::Checklists);
    }

    /** Steps as stored: titles trimmed, empty details null, keys dropped. */
    private function clean(array $data): array
    {
        $data['steps'] = collect($data['steps'])->map(fn (array $step) => [
            'title' => trim($step['title']),
            'details' => filled($step['details'] ?? null) ? trim($step['details']) : null,
            // Only equipment steps do anything when ticked, and only a step that does something carries the key.
            ...($data['applies_to'] === 'asset' && array_key_exists($step['does'] ?? '', ChecklistTemplate::STEP_EFFECTS) ? ['does' => $step['does']] : []),
        ])->values()->all();
        $data['name'] = trim($data['name']);
        $data['collect_equipment'] = $data['applies_to'] === 'employee' && ($data['collect_equipment'] ?? false);
        $data['organization_id'] = app(Tenancy::class)->tenant()->managesClients() ? ($data['organization_id'] ?? null) : null;

        return $data;
    }
}
