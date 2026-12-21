<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A change made to a client's systems. Never deleted: a mistaken
 * one is canceled. Written through App\Changes\SaveChange.
 */
class Change extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'chg';

    public const STATUSES = ['planned' => 'Planned', 'done' => 'Done', 'rolled_back' => 'Rolled back', 'cancelled' => 'Canceled'];

    protected array $auditExcept = ['description'];

    protected $fillable = ['title', 'reason', 'ticket_url', 'description', 'rollback', 'planned_for', 'done_at', 'requested_by_text'];

    protected function casts(): array
    {
        return ['planned_for' => 'datetime', 'done_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** @return HasMany<ChangeTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(ChangeTarget::class)->orderBy('id');
    }

    /** @return HasMany<ChangeFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(ChangeFile::class)->orderByRaw("field(role, 'before', 'after', 'other')")->orderBy('id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function requestedByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by_employee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function requester(): ?string
    {
        return $this->requestedByEmployee?->name ?? $this->requestedByUser?->name ?? $this->requested_by_text;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return ['planned' => 'warning', 'done' => 'success', 'rolled_back' => 'danger', 'cancelled' => 'gray'][$this->status] ?? 'gray';
    }

    /** When it happened, or is due to. */
    public function when(): ?Carbon
    {
        return $this->done_at ?? $this->planned_for;
    }
}
