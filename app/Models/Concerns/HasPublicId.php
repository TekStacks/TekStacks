<?php

namespace App\Models\Concerns;

use App\Support\PublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * The model's opaque public_id: assigned on creating, never fillable, never changed, and the
 * route key, so links, Livewire snapshots and Filament tables carry it instead of the integer
 * key. Each model names its prefix in PUBLIC_ID_PREFIX.
 *
 * @mixin Model
 */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function (Model $model) {
            $model->public_id ??= PublicId::generateUnique($model::class, static::PUBLIC_ID_PREFIX);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
