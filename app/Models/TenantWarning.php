<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A warning a site admin filed on a company, such as a library submission turned down for abuse. Admin site only. */
class TenantWarning extends Model
{
    use Audited;

    public const UPDATED_AT = null;

    protected $fillable = [];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
