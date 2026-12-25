<?php

namespace App\Assets;

use App\Auth\Actor;
use App\Models\Asset;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Support\Facades\DB;

/**
 * Removes equipment and its custody rows, for an import undone before anything used it. Needs assets.delete, or
 * imports.run while an import is being undone. Disposed equipment is kept for its history.
 */
final class DeleteAsset
{
    /** @throws Conflict when the equipment is disposed */
    public function __invoke(?Actor $actor, Asset $asset): void
    {
        Authorize::to($actor, 'assets.delete');
        if ($asset->isDisposed()) {
            throw new Conflict('Disposed equipment is kept for its history.');
        }

        DB::transaction(function () use ($asset) {
            app(Custody::class)->forget($asset);
            $asset->delete();
        });
    }
}
