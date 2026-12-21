<?php

namespace App\Catalog;

use App\Models\DeviceModel;
use App\Models\DeviceModelImage;
use App\Models\Tenant;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Builder;

#[Bind(NoLibrary::class)]
interface Library
{
    /**
     * Narrows a query to the device models a company sees; with no company, to what everyone sees.
     *
     * @param  Builder<DeviceModel>  $query
     */
    public function visible(Builder $query, ?Tenant $tenant): void;

    /** The image a rack shows for this device model and face, or null. */
    public function image(?int $deviceModelId, string $face): ?DeviceModelImage;

    /** Called before a company adds a device model of its own; throws a ValidationException to refuse it. */
    public function adding(Tenant $tenant): void;

    /** Whether a company may add makes of its own for its device models, where no shared library lists the makers. */
    public function ownMakes(): bool;
}
