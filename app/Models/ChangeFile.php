<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file from Files attached to a change: the state before it, after it, or something else. */
class ChangeFile extends Model
{
    use Audited;
    use BelongsToTenant;

    public const ROLES = ['before' => 'Before', 'after' => 'After', 'other' => 'Other'];

    protected $fillable = [];

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** @return BelongsTo<Change, $this> */
    public function change(): BelongsTo
    {
        return $this->belongsTo(Change::class);
    }
}
