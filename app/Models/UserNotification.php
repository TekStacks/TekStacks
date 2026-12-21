<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One in-app notification in a person's bell: its kind, and data holding a title, a short body and, under a target
 * kind's name, the public id of the record it points at (App\Notifications\NotificationTargets). Written only by
 * InAppChannel and marked read only by App\Notifications\Inbox. Read ones go after 90 days and any after 180.
 */
class UserNotification extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;
    use MassPrunable;

    public const PUBLIC_ID_PREFIX = 'ntf';

    /** Read after this many days, a notification is pruned; unread, after the longer one. */
    public const KEEP_READ_DAYS = 90;

    public const KEEP_DAYS = 180;

    protected $fillable = [];

    /** The title and body repeat the record's text (a private note's included); the log names whose and what kind. */
    protected array $auditExcept = ['tenant_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function title(): string
    {
        return (string) ($this->data['title'] ?? '');
    }

    public function body(): string
    {
        return (string) ($this->data['body'] ?? '');
    }

    /** The public id of the record of this target kind it points at, if any. */
    public function targetId(string $kind): ?string
    {
        $id = $this->data[$kind] ?? null;

        return is_string($id) ? $id : null;
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /** Read and older than 90 days, or any older than 180; pruned across companies. */
    public function prunable(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class)->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereNotNull('read_at')->where('created_at', '<', now()->subDays(self::KEEP_READ_DAYS)))
            ->orWhere('created_at', '<', now()->subDays(self::KEEP_DAYS)));
    }
}
