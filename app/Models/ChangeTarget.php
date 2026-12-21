<?php

namespace App\Models;

use App\Audit\Audited;
use App\Changes\TargetKinds;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One thing a change touched: a record in TekStacks, or something outside it named in words. */
class ChangeTarget extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'cht';

    protected $fillable = [];

    /** @return BelongsTo<Change, $this> */
    public function change(): BelongsTo
    {
        return $this->belongsTo(Change::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** A link to the record, when it still exists and the viewer may see it. */
    public function url(?User $viewer): ?string
    {
        $kind = TargetKinds::RECORDS[$this->kind] ?? null;

        return $kind && $this->subject && $viewer?->can($kind['can']) && TargetKinds::available($this->kind) ? route($kind['route'], $this->subject) : null;
    }
}
