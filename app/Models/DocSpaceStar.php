<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's star on a documentation space, which puts it first in their own list. */
class DocSpaceStar extends Model
{
    use Audited;
    use BelongsToTenant;

    protected $fillable = ['doc_space_id', 'user_id'];

    /** @return BelongsTo<DocSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(DocSpace::class, 'doc_space_id');
    }
}
