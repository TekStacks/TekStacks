<?php

namespace App\Models;

use App\Assets\AssetStatus;
use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A holding period: who had the asset, where, in what state, from when to
 * when. Written only by App\Assets\Custody, apart from loan_reminded_on (loans:remind).
 */
class AssetCustody extends Model
{
    use Audited;
    use BelongsToOrganization;

    protected $table = 'asset_custody';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'employee_snapshot' => 'array',
            'location_snapshot' => 'array',
            'asset_snapshot_start' => 'array',
            'asset_snapshot_end' => 'array',
            'accessories' => 'array',
            'accessories_missing' => 'array',
            'due_back_on' => 'date',
            'loan_reminded_on' => 'date',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Status, $this> */
    public function statusLabel(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<User, $this> */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_user_id');
    }

    /** The holder's name as it was, even if the employee was renamed since. */
    public function holderName(): ?string
    {
        return $this->employee_snapshot['name'] ?? null;
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function isLoan(): bool
    {
        return $this->due_back_on !== null && $this->employee_id !== null;
    }

    public function isOverdue(): bool
    {
        return $this->isLoan() && $this->isOpen() && $this->due_back_on->toDateString() < self::today();
    }

    /** Today in the company's time zone, as Y-m-d: the day a loan is compared with. */
    public static function today(): string
    {
        return now()->local()->toDateString();
    }

    /** "On loan until Oct 12" or "Overdue since Oct 12", for a loan. */
    public function loanDescription(): ?string
    {
        if (! $this->isLoan()) {
            return null;
        }

        return ($this->isOverdue() ? 'Overdue since ' : 'On loan until ').$this->due_back_on->format('M j');
    }
}
