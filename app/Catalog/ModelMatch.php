<?php

namespace App\Catalog;

use App\Models\DeviceModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Finding the device model for what is typed on the asset form, the API and imports, among the models the bound device
 * library lets the company see (App\Catalog\Library).
 */
class ModelMatch
{
    /** How a model name is compared: case, spaces and punctuation ignored. */
    public static function key(string $model): string
    {
        return Str::limit(preg_replace('/[^a-z0-9]/', '', mb_strtolower($model)), 160, '');
    }

    /**
     * Models for what is typed as the model: the make and type, once picked, must match; the model may be any part of
     * the name, so Dell, Server and "r740" find the PowerEdge R740. A model with no type recorded is still offered
     * under any type, after those that match it. Best first: the exact model, then models starting with what was typed,
     * then the rest; verified ones first within each.
     *
     * @return Collection<int, DeviceModel>
     */
    public function match(?string $make, ?string $model, int $limit = 5, ?string $typeKey = null): Collection
    {
        $key = self::key((string) $model);
        if (strlen($key) < 3) {
            return collect();
        }
        $makeKey = filled($make) ? self::key((string) $make) : null;
        $like = '%'.addcslashes($key, '%_').'%';

        return DeviceModel::query()->visibleTo()
            ->where(fn ($q) => $q->where('match_key', 'like', $like)->orWhere('aliases', 'like', $like))
            ->when($makeKey, fn ($q) => $q->whereRaw("REGEXP_REPLACE(LOWER(make), '[^a-z0-9]', '') = ?", [$makeKey]))
            ->when($typeKey, fn ($q) => $q->where(fn ($q) => $q->where('type_key', $typeKey)->orWhereNull('type_key')))
            ->orderByRaw('CASE WHEN match_key = ? THEN 0 WHEN match_key LIKE ? THEN 1 ELSE 2 END', [$key, addcslashes($key, '%_').'%'])
            ->when($typeKey, fn ($q) => $q->orderByRaw('type_key IS NULL'))
            ->orderByRaw('verified_at IS NULL')->orderBy('model')
            ->limit($limit)->get();
    }

    /** The one model that is exactly what was typed, within the make and type picked, or null. */
    public function exact(?string $make, ?string $model, ?string $typeKey = null): ?DeviceModel
    {
        $key = self::key((string) $model);
        $found = $this->match($make, $model, 2, $typeKey)->filter(fn (DeviceModel $d) => $d->match_key === $key || in_array($key, $d->aliases ?? [], true));

        return $found->count() === 1 ? $found->first() : null;
    }
}
