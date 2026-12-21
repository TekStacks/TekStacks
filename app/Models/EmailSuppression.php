<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * An address TekStacks will not mail: it hard bounced, its owner marked
 * our mail as spam, or someone suppressed it by hand. Platform wide, not per
 * tenant, because every account sends from the same SES identity.
 */
class EmailSuppression extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'sup';

    use Audited;

    public const BOUNCE = 'bounce';

    public const COMPLAINT = 'complaint';

    public const MANUAL = 'manual';

    protected $fillable = ['email', 'reason', 'sub_reason', 'payload'];

    /** The SES payload is evidence, not a change worth an audit diff. */
    protected array $auditExcept = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(fn (EmailSuppression $s) => $s->email = strtolower(trim($s->email)));
    }

    public static function isSuppressed(string $email): bool
    {
        return static::where('email', strtolower(trim($email)))->exists();
    }

    public static function suppress(string $email, string $reason, ?string $subReason = null, ?array $payload = null): self
    {
        return static::updateOrCreate(['email' => strtolower(trim($email))], [
            'reason' => $reason,
            'sub_reason' => $subReason,
            'payload' => $payload,
        ]);
    }
}
