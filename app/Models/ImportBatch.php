<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationOptional;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One import run or sync from a source, for one record type, in one client (none for one left by a connection with no client): who
 * started it, the connection it came through (for a source that connects), how many rows it proposed as new or changed
 * or found unchanged, and for a full sync of people or services how many it proposed as left or to cancel (`counts`),
 * and each row it refused, and each Employee cell of an incoming update it left out for naming nobody, with why
 * (`refused`, a list of {row, reason}).
 * A queued import also holds its state (queued, running, done or failed), the rows read so far of its total, why it
 * failed, the file it reads until it ends, the field each of the file's columns goes to (`columns`), the label given each column going to a field that takes
 * several (`labels`, by column position), the value set for
 * each field the file has no column for (`defaults`, by field), and the one field
 * rows are matched on when the importer picked one (`match_on`). A spreadsheet import keeps each row it read, with the
 * edits and decisions made on it, until it is completed or discarded; its counts then include rows matching more than
 * one record (`conflict`), and `refused` lists its invalid rows. Completing it is queued (`completing`) and records what
 * it did (`results`: the rows applied, unchanged, skipped and changed since the file was read, each row refused with
 * why, and when any, each Employee cell of a written row that named nobody, `unmatched`, a list of {row, reason}); it ends `completed` once no row is left, else stays `done` with the rows left. One discarded, or untouched for
 * EXPIRES_DAYS, keeps no rows and ends `discarded` or `expired`. An undo is a batch of its own, `completed` from the start:
 * it names the batch it undoes, holds the updates that reverse it, and lists each record it kept rather than delete,
 * with why (`kept`, a list of {record, reason}).
 */
class ImportBatch extends Model implements OrganizationOptional
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'imb';

    /** Days a spreadsheet import still under review is kept with no edit, decision or completion. */
    public const EXPIRES_DAYS = 90;

    /** @var list<string> */
    protected array $auditExcept = ['progress', 'file'];

    protected function casts(): array
    {
        return ['counts' => 'array', 'refused' => 'array', 'kept' => 'array', 'columns' => 'array', 'labels' => 'array', 'defaults' => 'array', 'results' => 'array'];
    }

    /** Whether completing it applied any row, whether or not the run got as far as recording what it did. */
    public function wroteRecords(): bool
    {
        return $this->updates()->withoutGlobalScope(OrganizationScope::class)->where('state', IncomingUpdate::APPLIED)->exists();
    }

    /** @return BelongsTo<User, $this> */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    /** @return BelongsTo<SourceConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(SourceConnection::class, 'source_connection_id');
    }

    /** @return BelongsTo<ImportBatch, $this> the batch this one undoes */
    public function undoes(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'undoes_import_batch_id');
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    /** @return HasMany<IncomingUpdate, $this> */
    public function updates(): HasMany
    {
        return $this->hasMany(IncomingUpdate::class);
    }
}
