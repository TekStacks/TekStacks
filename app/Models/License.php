<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What was bought for a piece of software: seats of a kind, a key, where and when it was bought and
 * when it renews. The key is encrypted and never in the activity log.
 */
class License extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'lic';

    public const KINDS = ['user' => 'Per employee', 'device' => 'Per machine', 'site' => 'Site or unlimited'];

    public const TERMS = ['month' => 'Month', 'year' => 'Year', '2_years' => '2 years', '3_years' => '3 years', 'perpetual' => 'Perpetual'];

    public const STATUSES = ['active' => 'Active', 'cancelled' => 'Canceled'];

    private const TERM_MONTHS = ['month' => 1, 'year' => 12, '2_years' => 24, '3_years' => 36];

    protected $fillable = ['name', 'kind', 'seats', 'license_key', 'vendor_id', 'order_number', 'purchased_on', 'term', 'expires_on', 'auto_renew', 'cost', 'status', 'notes'];

    /** Hidden, so it is never in the activity log, a Livewire snapshot or an array of the model. */
    protected $hidden = ['license_key'];

    protected function casts(): array
    {
        return ['license_key' => 'encrypted', 'seats' => 'integer', 'purchased_on' => 'date', 'expires_on' => 'date', 'auto_renew' => 'boolean',
            'cost' => 'decimal:2', 'reminded_on' => 'date', 'reminders_off' => 'boolean'];
    }

    /** @return BelongsTo<Software, $this> */
    public function software(): BelongsTo
    {
        return $this->belongsTo(Software::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<LicenseSeat, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(LicenseSeat::class);
    }

    /** The users reminded before it renews. @return BelongsToMany<User, $this> */
    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'license_subscribers')->withTimestamps();
    }

    public function scopeExpiringBy(Builder $query, Carbon $date): void
    {
        $query->where('status', 'active')->whereNotNull('expires_on')->where('expires_on', '<=', $date->toDateString());
    }

    public function label(): string
    {
        return trim(($this->software?->name ?? 'License').($this->name ? ', '.$this->name : ''));
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Who a seat goes to: an employee, or a piece of equipment for per device licenses. */
    public function seatsFor(): string
    {
        return $this->kind === 'device' ? 'asset' : 'employee';
    }

    /** "3 of 10", "3 of unlimited". Expects assignments_count when listed. */
    public function seatLine(): string
    {
        $used = $this->assignments_count ?? $this->assignments()->count();

        return $used.' of '.($this->seats ?? 'unlimited');
    }

    public function isOverAllocated(): bool
    {
        return $this->seats !== null && ($this->assignments_count ?? $this->assignments()->count()) > $this->seats;
    }

    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) now()->startOfDay()->diffInDays($this->expires_on, false) : null;
    }

    public function expiryLine(): ?string
    {
        $days = $this->daysLeft();
        if ($days === null || $this->status === 'cancelled' || $this->term === 'perpetual') {
            return null;
        }
        $verb = $this->auto_renew ? 'Renews' : 'Expires';

        return match (true) {
            $days < 0 => ($this->auto_renew ? 'Renewal was due ' : 'Expired ').trans_choice(':count day ago|:count days ago', -$days),
            $days === 0 => "{$verb} today",
            default => "{$verb} ".trans_choice('in :count day|in :count days', $days),
        };
    }

    public function expiryColor(): string
    {
        $days = $this->daysLeft();

        return match (true) {
            $days === null || $this->status === 'cancelled' => 'gray',
            $days < 0 => 'danger',
            $days <= 30 => 'warning',
            default => 'success',
        };
    }

    public function nextExpiry(): ?Carbon
    {
        $months = self::TERM_MONTHS[$this->term] ?? null;

        return $months && $this->expires_on ? $this->expires_on->copy()->addMonthsNoOverflow($months) : null;
    }

    /** "ABCD…WXYZ": enough to recognize the key without showing it. */
    public function maskedKey(): ?string
    {
        $key = (string) $this->license_key;
        if ($key === '') {
            return null;
        }

        return mb_strlen($key) <= 8 ? str_repeat('•', mb_strlen($key)) : mb_substr($key, 0, 4).str_repeat('•', 6).mb_substr($key, -4);
    }
}
