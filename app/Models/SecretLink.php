<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A secret on a record: one secret can be on many records, a record can have many secrets. */
class SecretLink extends Model
{
    use Audited;
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['secret_id', 'linkable_type', 'linkable_id'];

    /** @return BelongsTo<Secret, $this> */
    public function secret(): BelongsTo
    {
        return $this->belongsTo(Secret::class);
    }

    public function linkable(): MorphTo
    {
        return $this->morphTo();
    }
}
