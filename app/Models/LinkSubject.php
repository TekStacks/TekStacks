<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A record a link belongs to: equipment, a location, a vendor or a service. */
class LinkSubject extends Model
{
    use Audited;

    protected $fillable = ['link_id', 'subject_type', 'subject_id'];

    /** @return BelongsTo<Link, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(Link::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
