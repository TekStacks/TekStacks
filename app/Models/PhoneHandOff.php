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
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One task lent from a computer to a phone: photos of a record, a location's image,
 * or scans into a field. Written only by App\HandOffs\PhoneHandOffs, which records the start and the phone's claim in
 * the audit log; the rest (closing, the list of results) is bookkeeping on a record that lives ten minutes, and each
 * photo is audited where it lands.
 */
class PhoneHandOff extends Model
{
    use Audited;
    use BelongsToTenant;
    use HasPublicId;
    use MassPrunable;

    public const PUBLIC_ID_PREFIX = 'hof';

    public const PHOTOS = 'photos';

    public const SCAN = 'scan';

    /** One photo that becomes a location's image (App\Locations\LocationImage). */
    public const IMAGE = 'image';

    /** How long a link works. */
    public const MINUTES = 10;

    /** Results kept per hand off: plenty for a rack's photos or a run of scans. */
    public const MAX_RESULTS = 50;

    protected $fillable = [];

    protected $hidden = ['token_hash', 'claim_hash'];

    /** Logged by App\HandOffs\PhoneHandOffs on the record, with the task in words, as FileShare is by ShareLinks. */
    protected array $auditExcept = ['public_id', 'tenant_id', 'organization_id', 'user_id', 'kind', 'field', 'subject_type', 'subject_id',
        'expires_at', 'claimed_at', 'claim_agent', 'closed_at', 'results'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'claimed_at' => 'datetime', 'closed_at' => 'datetime', 'results' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->expires_at->isFuture();
    }

    /** @return list<array{type: string, value: string, at: string}> */
    public function resultList(): array
    {
        return array_values($this->results ?? []);
    }

    public function photoCount(): int
    {
        return count(array_filter($this->resultList(), fn (array $r) => $r['type'] === 'photo'));
    }

    /** Kept a day after it ends, pruned hourly. Platform code: the prune runs outside any company. */
    public function prunable(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class)->where('expires_at', '<', now()->subDay());
    }
}
