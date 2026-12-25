<?php

namespace App\Imports;

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\User;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Discards a spreadsheet import under review: its rows, with every edit and decision made on them, are deleted and
 * nothing is written to records. Logged once on the batch. Needs imports.run and the permission to see the record type.
 *
 * @api
 */
final class DiscardImport
{
    /**
     * @throws AuthorizationException without imports.run or the permission to see the record type
     * @throws Conflict when the import is being completed, or was already completed or discarded
     */
    public function __invoke(User $user, ImportBatch $batch): void
    {
        Authorize::to($user, 'imports.run');
        if ($batch->source !== 'spreadsheet' || ! RecordTypes::viewable($user, $batch->record_type)) {
            throw new AuthorizationException('You do not have permission to do that.');
        }

        DB::transaction(function () use ($batch) {
            $fresh = ImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();
            if ($fresh?->state !== 'done') {
                throw new Conflict('This import was already completed or discarded.');
            }
            ImportRow::query()->where('import_batch_id', $fresh->getKey())->delete();
            $fresh->forceFill(['state' => 'discarded'])->save();
        });
    }
}
