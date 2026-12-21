<?php

namespace App\Catalog;

use App\Models\DeviceModel;
use App\Models\DeviceModelImage;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

class NoLibrary implements Library
{
    public function visible(Builder $query, ?Tenant $tenant): void
    {
        $query->where(fn (Builder $q) => $q->where('library_status', DeviceModel::LISTED)
            ->when($tenant, fn (Builder $q) => $q->orWhere('added_by_company_id', $tenant->getKey())));
    }

    /** Only the library's own images: the core has no way to verify a company's upload, so none is shown. */
    public function image(?int $deviceModelId, string $face): ?DeviceModelImage
    {
        if (! $deviceModelId || ! DeviceModel::visibleTo()->whereKey($deviceModelId)->exists()) {
            return null;
        }

        return DeviceModelImage::where('device_model_id', $deviceModelId)->where('face', $face)->where('source', 'library')
            ->whereNull('removed_at')->latest('id')->first();
    }

    public function adding(Tenant $tenant): void {}

    public function ownMakes(): bool
    {
        return true;
    }
}
