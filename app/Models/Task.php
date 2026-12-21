<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A to-do for the team, optionally about a piece of equipment. Done tasks are kept. */
class Task extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'tsk';

    protected $fillable = ['title', 'notes', 'due_on', 'assigned_to_user_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task) {
            $task->created_by_user_id ??= auth()->id();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at');
    }

    public function isOverdue(): bool
    {
        return $this->completed_at === null && $this->due_on !== null && $this->due_on->lt(today(app(Tenancy::class)->tenant()->timezone ?: 'UTC'));
    }

    public function complete(User $by): void
    {
        $this->forceFill(['completed_at' => now(), 'completed_by_user_id' => $by->getKey()])->save();
    }
}
