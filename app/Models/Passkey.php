<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Passkeys\Passkey as PackagePasskey;

/** A company user's passkey. Admins have their own (AdminPasskey). */
class Passkey extends PackagePasskey
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'pky';

    protected $table = 'passkeys';

    protected $hidden = ['credential'];

    /** The credential is a public key and a counter; the activity log needs only the name. */
    protected array $auditExcept = ['credential', 'credential_id', 'last_used_at'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
