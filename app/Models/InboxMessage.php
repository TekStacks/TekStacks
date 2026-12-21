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
 * One message in a person's Inbox: a mail that was not sent because the install's mail is off, kept as it
 * would have been mailed. The body is its paragraphs as text, in order; each action is a label and a link, placed
 * before the paragraph at its index. Written, marked read and deleted only by App\Inbox\Inbox. Kept a year.
 */
class InboxMessage extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;
    use MassPrunable;

    public const PUBLIC_ID_PREFIX = 'msg';

    protected $fillable = [];

    /** The message repeats the records it names; the log says whose and what kind. */
    protected array $auditExcept = ['tenant_id', 'subject', 'body', 'actions'];

    protected function casts(): array
    {
        return ['body' => 'array', 'actions' => 'array', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /** @return list<string> */
    public function paragraphs(): array
    {
        return array_values(array_map('strval', $this->body ?? []));
    }

    /**
     * The actions placed before paragraph $index; past the last paragraph, the ones left.
     *
     * @return list<array{label: string, url: string}>
     */
    public function actionsAt(int $index): array
    {
        return array_values(array_filter($this->actions ?? [], fn (array $action) => (int) $action['at'] === $index));
    }

    /** The first paragraph after the greeting, for the list. */
    public function excerpt(): string
    {
        return $this->paragraphs()[1] ?? $this->paragraphs()[0] ?? '';
    }

    /** Older than a year; pruned across companies. */
    public function prunable(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class)->where('created_at', '<', now()->subYear());
    }
}
