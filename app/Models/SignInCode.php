<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A one-time code emailed as the second sign in step. Written only by App\Auth\SignIn\SignInCodes. */
class SignInCode extends Model
{
    use Audited;
    use MassPrunable;

    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    /** Codes come and go by the minute; the sign in itself is what the audit log records. */
    protected array $auditExcept = ['attempts', 'consumed_at', 'expires_at', 'sent_to', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** Kept a day, pruned hourly. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subHours(24));
    }
}
