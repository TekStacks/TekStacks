<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row a spreadsheet import read, kept until the import is completed or discarded. It holds the row's values as read
 * (`values`, by field, with those set for the import on a row adding a record), how it was read (`status`: new, changed, unchanged, conflict or invalid), why it is invalid
 * (`reason`, and `errors` by field), the record it changes (`record_id`), every record it matched (`candidates`), the fields that differ from its record, old beside new (`changes`), the list values it names
 * that the company lacks (`proposed`, a list of [record type, name]), and the other rows of the file that repeat its keys
 * or record, or share its name (`flags`, {repeated, shared_name}). The person reviewing it adds the values they typed
 * (`edits`, by field, null to clear one), a choice per field between the existing and the imported value (`choices`),
 * a skip, and the candidate picked (`picked_id`) or the choice to create it as new (`as_new`). A row whose record
 * changed after the file was read, found as the import is completed, is `stale` until it is decided again. Secret
 * values are held encrypted.
 */
class ImportRow extends Model
{
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'imr';

    protected function casts(): array
    {
        return ['values' => 'array', 'errors' => 'array', 'candidates' => 'array', 'changes' => 'array', 'proposed' => 'array', 'flags' => 'array',
            'edits' => 'array', 'choices' => 'array', 'skipped' => 'boolean', 'as_new' => 'boolean', 'stale' => 'boolean'];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /**
     * The row's values with the person's edits over them, a cleared field left out.
     *
     * @return array<string, string>
     */
    public function effective(): array
    {
        return array_filter([...$this->values, ...$this->edits ?? []], fn (?string $value) => $value !== null);
    }
}
