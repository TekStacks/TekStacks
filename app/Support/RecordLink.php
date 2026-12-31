<?php

namespace App\Support;

use App\Features\Feature;
use App\Models\Asset;
use App\Models\License;
use App\Models\Service;
use App\Models\Software;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WarrantyContract;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The link to a record in an email or the calendar feed. A company that manages clients gets one that opens whichever
 * client the reader is working in; any other company gets the page's own address.
 */
final class RecordLink
{
    /**
     * @param  Tenant  $tenant  the company $record belongs to
     * @param  Model  $record  equipment, a service, software, a license (its software's page) or a warranty contract
     */
    public static function for(Tenant $tenant, Model $record): string
    {
        $record = $record instanceof License ? $record->software : $record;

        return $tenant->url($tenant->managesClients()
            ? route('records.open', $record, absolute: false)
            : self::page($record));
    }

    /** The path of the page $record is read on. */
    public static function page(Model $record): string
    {
        return match (true) {
            $record instanceof Asset => route('assets.show', $record, absolute: false),
            $record instanceof Service => route('services.show', $record, absolute: false),
            $record instanceof Software => route('software.show', $record, absolute: false),
            // A contract has no page of its own: the equipment it covers.
            $record instanceof WarrantyContract => route('assets.index', ['filters' => ['warranty_contract_id' => ['value' => $record->public_id]]], absolute: false),
            default => throw new InvalidArgumentException('No page for '.$record::class.'.'),
        };
    }

    /**
     * The record of any client of the current company that $publicId names. Null when there is none or $user may not
     * see it, never saying which.
     */
    public static function find(User $user, string $publicId): ?Model
    {
        $tenant = app(Tenancy::class)->tenant();
        [$model, $visible] = match (Str::before($publicId, '_')) {
            Asset::PUBLIC_ID_PREFIX => [Asset::class, fn (Asset $asset) => $user->can('view', $asset)],
            Service::PUBLIC_ID_PREFIX => [Service::class, fn () => $tenant->hasFeature(Feature::Services) && $user->can('services.view')],
            Software::PUBLIC_ID_PREFIX => [Software::class, fn () => $tenant->hasFeature(Feature::Licenses) && $user->can('licenses.view')],
            WarrantyContract::PUBLIC_ID_PREFIX => [WarrantyContract::class, fn () => $user->can('viewAny', Asset::class)],
            default => [null, null],
        };
        $record = $model === null ? null : $model::withoutGlobalScope(OrganizationScope::class)->where('public_id', $publicId)->first();

        return $record !== null && $visible($record) ? $record : null;
    }
}
