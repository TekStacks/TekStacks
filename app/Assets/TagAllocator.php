<?php

namespace App\Assets;

use App\Models\Asset;
use App\Models\AssetTagSeries;
use App\Tenancy\OrganizationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes the next tag from a series. The series row is locked for the rest of
 * the caller's transaction, so two people adding equipment at once never get
 * the same number. A number already on an asset (a pre printed label typed in
 * by hand) is skipped.
 */
class TagAllocator
{
    public function next(AssetTagSeries $series): string
    {
        if ($series->isPreprinted()) {
            throw ValidationException::withMessages(['asset_tag' => "{$series->name} is pre-printed: scan or type the tag on the label."]);
        }

        return DB::transaction(function () use ($series) {
            $locked = AssetTagSeries::whereKey($series->getKey())->lockForUpdate()->firstOrFail();

            for ($number = $locked->next_number; $locked->end_number === null || $number <= $locked->end_number; $number++) {
                $tag = $locked->format($number);

                $taken = Asset::withoutGlobalScope(OrganizationScope::class)
                    ->where('organization_id', $locked->organization_id)->where('asset_tag', $tag)->exists();

                if (! $taken) {
                    $locked->forceFill(['next_number' => $number + 1])->save();

                    return $tag;
                }
            }

            $locked->forceFill(['next_number' => $number])->save();

            throw ValidationException::withMessages(['asset_tag' => "The {$locked->name} series is used up."]);
        });
    }

    /**
     * The series a typed tag belongs to, checked against its range. Null when
     * the tag matches no series, which is fine: free form tags are allowed.
     */
    public function seriesFor(string $tag): ?AssetTagSeries
    {
        foreach (AssetTagSeries::active()->get() as $series) {
            $number = $series->numberOf($tag);

            if ($number === null) {
                continue;
            }

            if (! $series->inRange($number)) {
                throw ValidationException::withMessages(['asset_tag' => "{$tag} is outside the {$series->name} series ({$series->format($series->start_number)} to ".($series->end_number ? $series->format($series->end_number) : 'no end').').']);
            }

            return $series;
        }

        return null;
    }
}
