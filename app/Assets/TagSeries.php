<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Models\AssetTagSeries;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Asset tag series and the parts of a pre-printed batch handed to people. A series
 * keeps its kind and first number once created. Each needs tags.manage.
 */
final class TagSeries
{
    /** @param  array<string, mixed>  $data  the series' fillable fields; default_for_user_id an integer key */
    public function save(?Actor $actor, ?AssetTagSeries $series, array $data): AssetTagSeries
    {
        Authorize::to($actor, 'tags.manage');

        $data = Arr::only($data, $series === null
            ? ['name', 'kind', 'prefix', 'suffix', 'padding', 'start_number', 'end_number', 'default_for_user_id']
            : ['name', 'prefix', 'suffix', 'padding', 'end_number', 'default_for_user_id']);
        $kind = $series?->kind ?? ($data['kind'] ?? AssetTagSeries::NUMBERED);
        $start = $series?->start_number ?? $data['start_number'] ?? 0;
        $sometimes = $series === null ? [] : ['sometimes'];

        Validator::make($data, [
            'kind' => ['sometimes', Rule::in([AssetTagSeries::NUMBERED, AssetTagSeries::PREPRINTED])],
            'name' => [...$sometimes, 'required', 'string', 'max:100', Rule::unique('asset_tag_series', 'name')
                ->where('organization_id', $series?->organization_id ?? app(Tenancy::class)->organization()->getKey())->ignore($series?->getKey())],
            'prefix' => ['nullable', 'string', 'max:30'],
            'suffix' => ['nullable', 'string', 'max:30'],
            'padding' => [...$sometimes, 'required', 'integer', 'min:0', 'max:12'],
            'start_number' => [...$sometimes, 'required', 'integer', 'min:0'],
            'end_number' => [...$sometimes, $kind === AssetTagSeries::PREPRINTED ? 'required' : 'nullable', 'integer', 'min:0', 'gte:'.(int) $start],
            'default_for_user_id' => ['nullable', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => User::whereNull('deactivated_at')->whereKey($value)->exists()
                || $fail('Pick one of the listed people.')],
        ], ['end_number.gte' => 'The last number must be at least the first.'], ['default_for_user_id' => 'handed to', 'end_number' => 'last number', 'start_number' => 'first number', 'padding' => 'digits'])->validate();

        if ($series !== null) {
            $series->update($data);

            return $series;
        }

        return AssetTagSeries::create($data);
    }

    /**
     * Replaces who holds which part of a pre-printed batch. Ranges may not overlap or leave the batch.
     *
     * @param  list<array{user_id: int, first_number: int, last_number: int, note?: ?string}>  $ranges  user_id an integer key
     */
    public function handOut(?Actor $actor, AssetTagSeries $series, array $ranges): void
    {
        Authorize::to($actor, 'tags.manage');
        if (! $series->isPreprinted() || $series->archived_at !== null) {
            throw new Conflict('Only a pre-printed batch in use is handed out.');
        }

        Validator::make(['ranges' => $ranges], [
            'ranges' => ['array'],
            'ranges.*.user_id' => ['required', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => User::whereNull('deactivated_at')->whereKey($value)->exists()
                || $fail('Pick one of the listed people.')],
            'ranges.*.first_number' => ['required', 'integer', 'min:'.$series->start_number, 'max:'.$series->end_number],
            'ranges.*.last_number' => ['required', 'integer', 'gte:ranges.*.first_number', 'min:'.$series->start_number, 'max:'.$series->end_number],
            'ranges.*.note' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $ranges = collect($ranges)->map(fn (array $range) => Arr::only($range, ['user_id', 'first_number', 'last_number', 'note']))->sortBy('first_number')->values();
        foreach ($ranges as $i => $range) {
            if ($i > 0 && (int) $range['first_number'] <= (int) $ranges[$i - 1]['last_number']) {
                throw ValidationException::withMessages(['ranges' => "{$series->format((int) $range['first_number'])} is already in another range."]);
            }
        }

        DB::transaction(function () use ($series, $ranges) {
            $series->ranges()->get()->each->delete();
            $ranges->each(fn (array $range) => $series->ranges()->create($range));
        });
    }

    public function archive(?Actor $actor, AssetTagSeries $series, bool $archived = true): void
    {
        Authorize::to($actor, 'tags.manage');

        $series->forceFill(['archived_at' => $archived ? now() : null])->save();
    }
}
