<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lookup a Resources tool ran: the tool, its target, who ran it and when, and the result as the tool shows it.
 * Shared by everyone in the company, across its clients. Saving one is not audited, since the history is the record;
 * removing one is.
 */
class Lookup extends Model
{
    use BelongsToTenant;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'lkp';

    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['incomplete' => 'boolean', 'result' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
