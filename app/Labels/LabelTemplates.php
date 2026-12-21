<?php

namespace App\Labels;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\LabelTemplate;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The company's label templates. There is always one default while any exist. Each needs tags.manage and the
 * LabelTemplates plan feature.
 */
final class LabelTemplates
{
    /**
     * @param  array<string, mixed>  $data  the template's fields, plus size: a key of LabelTemplate::SIZES, or custom with
     *                                      a width and height
     */
    public function save(?Actor $actor, ?LabelTemplate $template, array $data): LabelTemplate
    {
        Authorize::to($actor, 'tags.manage', Feature::LabelTemplates);

        $data = Arr::only($data, ['name', 'size', 'width_in', 'height_in', 'dpi', 'code', 'lines', 'free_text', 'is_default']);
        if ($template !== null) {
            // On an edit, what is not given is kept.
            $data = [...$template->only(['name', 'width_in', 'height_in', 'dpi', 'code', 'lines', 'free_text', 'is_default']), 'size' => 'custom', ...$data];
        }
        $custom = ($data['size'] ?? 'custom') === 'custom';
        Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'size' => ['required', Rule::in([...array_keys(LabelTemplate::SIZES), 'custom'])],
            'width_in' => [$custom ? 'required' : 'nullable', 'numeric', 'min:0.5', 'max:4'],
            'height_in' => [$custom ? 'required' : 'nullable', 'numeric', 'min:0.4', 'max:4'],
            'dpi' => ['required', Rule::in(array_keys(LabelTemplate::DPIS))],
            'code' => ['required', Rule::in(array_keys(LabelTemplate::CODES))],
            'lines' => ['nullable', 'array', fn (string $attribute, mixed $value, \Closure $fail) => ! (is_array($value) && in_array('owner', $value, true) && in_array('owner_short', $value, true))
                || $fail('Choose the full name or the short name for Property of, not both.')],
            'free_text' => ['nullable', 'string', 'max:120'],
            'is_default' => ['sometimes', 'boolean'],
        ], [], ['width_in' => 'width', 'height_in' => 'height', 'dpi' => 'printer resolution'])->validate();

        if (! $custom) {
            [$data['width_in'], $data['height_in']] = array_map('floatval', explode('x', $data['size']));
        }
        unset($data['size']);
        $template ??= new LabelTemplate;

        DB::transaction(function () use ($template, $data) {
            $template->fill([...$data, 'lines' => array_values(array_intersect(array_keys(LabelTemplate::LINES), $data['lines'] ?? [])),
                'free_text' => filled($data['free_text'] ?? null) ? trim($data['free_text']) : null])->save();
            if ($template->is_default || ! LabelTemplate::where('is_default', true)->exists()) {
                LabelTemplate::whereKeyNot($template->getKey())->update(['is_default' => false]);
                $template->forceFill(['is_default' => true])->save();
            }
        });

        return $template;
    }

    /** Labels already printed are not affected. The oldest left becomes the default when the default goes. */
    public function delete(?Actor $actor, LabelTemplate $template): void
    {
        Authorize::to($actor, 'tags.manage', Feature::LabelTemplates);

        DB::transaction(function () use ($template) {
            $template->delete();
            if (! LabelTemplate::where('is_default', true)->exists()) {
                LabelTemplate::query()->orderBy('id')->first()?->forceFill(['is_default' => true])->save();
            }
        });
    }
}
