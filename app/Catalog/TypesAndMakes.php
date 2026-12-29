<?php

namespace App\Catalog;

use App\Assets\CustomFields;
use App\Auth\Actor;
use App\Models\Asset;
use App\Models\AssetField;
use App\Models\AssetType;
use App\Models\Manufacturer;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Equipment types and makes: the company adds its own, renames and merges them, and archives them or hides a built in
 * one for itself only. Each needs catalog.manage.
 */
final class TypesAndMakes
{
    /** @param  class-string<AssetType|Manufacturer>  $model */
    public function create(?Actor $actor, string $model, string $name): AssetType|Manufacturer
    {
        Authorize::to($actor, 'catalog.manage');
        $this->validate($model, $name);

        return $model::create(['name' => trim($name)]);
    }

    public function rename(?Actor $actor, AssetType|Manufacturer $entry, string $name): void
    {
        Authorize::to($actor, 'catalog.manage');
        if ($entry->isBuiltIn()) {
            throw new Conflict('A built in entry cannot be renamed.');
        }
        $this->validate($entry::class, $name, $entry);

        $entry->update(['name' => trim($name)]);
    }

    /** Archives the company's own entry, or hides a built in one for this company. */
    public function archive(?Actor $actor, AssetType|Manufacturer $entry, bool $archived = true): void
    {
        Authorize::to($actor, 'catalog.manage');

        $entry->archiveHere($archived);
    }

    /** Removes the company's own entry, for an import undone before anything used it. A built in one is never removed. */
    public function delete(?Actor $actor, AssetType|Manufacturer $entry): void
    {
        Authorize::to($actor, 'catalog.manage');
        if ($entry->isBuiltIn()) {
            throw new Conflict('A built in entry cannot be deleted.');
        }

        $entry->delete();
    }

    /** Points every use of $from at $into and removes $from. Returns how much equipment moved. */
    public function merge(?Actor $actor, AssetType|Manufacturer $from, AssetType|Manufacturer $into): int
    {
        Authorize::to($actor, 'catalog.manage');
        if ($from->isBuiltIn()) {
            throw new Conflict('A built in entry cannot be merged.');
        }
        if ($from::class !== $into::class || $from->is($into)) {
            throw new InvalidArgumentException('Merge into another entry of the same kind.');
        }
        $column = $from instanceof AssetType ? 'asset_type_id' : 'manufacturer_id';

        return DB::transaction(function () use ($from, $into, $column) {
            $assets = Asset::withoutGlobalScope(OrganizationScope::class)->where($column, $from->getKey())->get();
            foreach ($assets as $asset) {
                $asset->forceFill([$column => $into->getKey()])->save();
            }

            if ($from instanceof AssetType) {
                AssetField::whereHas('types', fn ($q) => $q->whereKey($from->getKey()))->get()->each(fn (AssetField $f) => CustomFields::placeOn($f,
                    $f->types()->pluck('asset_types.id')->map(fn (int $id) => $id === $from->getKey() ? $into->getKey() : $id)->unique()->values()->all()));
                $tenant = app(Tenancy::class)->tenant();
                $years = $tenant->settings['lifecycle_years'] ?? [];
                if (isset($years[$from->getKey()]) && ! isset($years[$into->getKey()])) {
                    $years[$into->getKey()] = $years[$from->getKey()];
                }
                unset($years[$from->getKey()]);
                $tenant->forceFill(['settings' => [...($tenant->settings ?? []), 'lifecycle_years' => $years]])->save();
            }

            $from->delete();

            return $assets->count();
        });
    }

    /** @param  class-string<AssetType|Manufacturer>  $model */
    private function validate(string $model, string $name, AssetType|Manufacturer|null $except = null): void
    {
        if (! in_array($model, [AssetType::class, Manufacturer::class], true)) {
            throw new InvalidArgumentException("{$model} is not a type or a make.");
        }

        Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:80',
            fn (string $attribute, mixed $value, \Closure $fail) => ! $model::where('name', $value)->whereKeyNot($except?->getKey() ?? 0)->exists()
                || $fail('There is already one with that name. Merge into it instead.')]])->validate();
    }
}
