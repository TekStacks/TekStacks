<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A browser that has signed in to a user's account. Never deleted; a revoked one is never recognized again. */
class KnownDevice extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'dev';

    protected $hidden = ['token_hash'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
