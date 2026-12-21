<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Model;

/**
 * One message to one address, written as it is sent. SES events update its
 * status by message id, so an account can see that an invitation bounced.
 * Not tenant scoped: some mail (find my sign in) goes out before any tenant.
 */
class SentEmail extends Model
{
    use Audited;

    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    public const BOUNCED = 'bounced';

    public const COMPLAINED = 'complained';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'status_at' => 'datetime',
        ];
    }

    /** Sending writes a row per message; only a change of status is worth auditing. */
    protected array $auditExcept = ['tenant_id', 'email', 'subject', 'ses_message_id', 'sent_at'];
}
