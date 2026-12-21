<?php

namespace App\Tenancy\Concerns;

use App\Tenancy\SharedOrTenantScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A row is either built in (tenant_id null, created by a migration) or a tenant's own. A tenant creates only its own
 * and never edits a built in.
 */
trait SharedOrTenantOwned
{
    public static function bootSharedOrTenantOwned(): void
    {
        static::addGlobalScope(new SharedOrTenantScope);

        static::creating(function (Model $model) {
            $tenancy = app(Tenancy::class);

            if (! $tenancy->initialized()) {
                throw new LogicException('Built in '.$model::class.' rows are created by migrations only.');
            }

            $model->setAttribute('tenant_id', $tenancy->tenant()->getKey());
        });

        $guard = function (Model $model) {
            $tenancy = app(Tenancy::class);
            $original = $model->getOriginal('tenant_id');

            if ($original === null || ! $tenancy->initialized() || (int) $original !== (int) $tenancy->tenant()->getKey() || $model->isDirty('tenant_id')) {
                throw new LogicException('Only the tenant that added this '.class_basename($model).' can change it.');
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    public function isBuiltIn(): bool
    {
        return $this->getAttribute('tenant_id') === null;
    }

    /** Built in rows this company hid, kept in its settings under hidden_{table}. @return list<int> */
    public static function hiddenHere(): array
    {
        $tenancy = app(Tenancy::class);

        return $tenancy->initialized() ? array_map('intval', $tenancy->tenant()->settings['hidden_'.(new static)->getTable()] ?? []) : [];
    }

    public function scopeOffered(Builder $query, mixed $keep = null): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereNull($this->qualifyColumn('archived_at'))->whereNotIn($this->qualifyColumn('id'), static::hiddenHere()))
            ->when(filled($keep), fn (Builder $q) => $q->orWhere($this->qualifyColumn('id'), $keep)));
    }

    public function isArchivedHere(): bool
    {
        return $this->isBuiltIn() ? in_array((int) $this->getKey(), static::hiddenHere(), true) : $this->getAttribute('archived_at') !== null;
    }

    public function archiveHere(bool $archived = true): void
    {
        if (! $this->isBuiltIn()) {
            $this->forceFill(['archived_at' => $archived ? now() : null])->save();

            return;
        }

        $tenant = app(Tenancy::class)->tenant();
        $key = 'hidden_'.$this->getTable();
        $hidden = collect(static::hiddenHere())->reject(fn (int $id) => $id === (int) $this->getKey());
        $tenant->forceFill(['settings' => [...($tenant->settings ?? []), $key => ($archived ? $hidden->push((int) $this->getKey()) : $hidden)->values()->all()]])->save();
    }
}
