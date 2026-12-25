<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Something a client pays for on a term: a domain, a certificate,
 * hosting, a subscription. Expired is worked out from expires_on, never stored.
 */
class Service extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'svc';

    public const KINDS = ['domain' => 'Domain', 'certificate' => 'SSL certificate', 'hosting' => 'Hosting', 'subscription' => 'Subscription', 'support' => 'Support contract', 'other' => 'Other'];

    /** The kinds that read Active, Expiring, Expired or Let go, with Let go in place of a status. */
    public const KINDS_WITH_STATES = ['domain', 'certificate'];

    public const TERMS = ['month' => 'Month', 'year' => 'Year', '2_years' => '2 years', '3_years' => '3 years', 'one_time' => 'One time'];

    public const STATUSES = ['active' => 'Active', 'cancelled' => 'Canceled'];

    /** Months each renewable term adds. */
    private const TERM_MONTHS = ['month' => 1, 'year' => 12, '2_years' => 24, '3_years' => 36];

    protected $fillable = ['name', 'kind', 'vendor_id', 'internal', 'account_number', 'provider_id', 'reference', 'portal_url', 'cost', 'term', 'quantity',
        'purchased_on', 'expires_on', 'auto_renew', 'status', 'dns_host', 'dns_service_id', 'hostnames', 'issuer', 'notes'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:2', 'quantity' => 'integer', 'purchased_on' => 'date', 'expires_on' => 'date', 'auto_renew' => 'boolean', 'internal' => 'boolean',
            'checked_at' => 'datetime', 'found_expires_on' => 'date', 'check_failures' => 'integer', 'checks_notice_owed' => 'array', 'reminded_on' => 'date', 'reminders_off' => 'boolean'];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** The service a domain's DNS is hosted at, one of its client's. @return BelongsTo<Service, $this> */
    public function dnsService(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'dns_service_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** The domains whose DNS is hosted at it, by name. @return HasMany<Service, $this> */
    public function dnsDomains(): HasMany
    {
        return $this->hasMany(Service::class, 'dns_service_id')->withoutGlobalScope(OrganizationScope::class)->orderBy('name');
    }

    /** The users reminded before it expires. @return BelongsToMany<User, $this> */
    public function subscribers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'service_subscribers')->withTimestamps();
    }

    /** The Documentation pages related to it. @return BelongsToMany<DocPage, $this> */
    public function relatedDocs(): BelongsToMany
    {
        return $this->belongsToMany(DocPage::class, 'doc_page_service')->orderBy('title');
    }

    /** Days before expiry a reminder goes out, unless the company chose others. */
    public const DEFAULT_REMINDER_DAYS = [30, 7, 1];

    /** Active ones expiring by $date, past ones included. */
    public function scopeExpiringBy(Builder $query, Carbon $date): void
    {
        $query->where('status', 'active')->whereNotNull('expires_on')->where('expires_on', '<=', $date->toDateString());
    }

    /** Where it was bought: "Internal CA" for a certificate from the company's own certificate authority, else the vendor's name. */
    public function purchasedFrom(): ?string
    {
        return $this->internal ? 'Internal CA' : $this->vendor?->name;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Days until it expires; negative once past. Null without a date. */
    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) now()->startOfDay()->diffInDays($this->expires_on, false) : null;
    }

    /** "Expires in 12 days", "Expired 3 days ago", "Renews automatically in 40 days", "Canceled", or "Let go" for a domain or certificate. */
    public function expiryLine(): ?string
    {
        $days = $this->daysLeft();
        if ($days === null || $this->status === 'cancelled') {
            return $this->status === 'cancelled' ? ($this->state() ?? 'Canceled') : null;
        }

        return match (true) {
            $days < 0 => 'Expired '.trans_choice(':count day|:count days', -$days).' ago',
            $days === 0 => ($this->auto_renew ? 'Renews' : 'Expires').' today',
            default => ($this->auto_renew ? 'Renews automatically' : 'Expires').' in '.trans_choice(':count day|:count days', $days),
        };
    }

    /**
     * A domain's or certificate's state: "Let go" when dropped on purpose, else Active, Expiring within 30 days, or
     * Expired. Null for other kinds.
     */
    public function state(): ?string
    {
        if (! $this->hasStates()) {
            return null;
        }
        $days = $this->daysLeft();

        return match (true) {
            $this->status === 'cancelled' => 'Let go',
            $days !== null && $days < 0 => 'Expired',
            $days !== null && $days <= 30 => 'Expiring',
            default => 'Active',
        };
    }

    /** Whether it reads Active, Expiring, Expired or Let go, with Let go in place of a status: a domain or a certificate. */
    public function hasStates(): bool
    {
        return in_array($this->kind, self::KINDS_WITH_STATES, true);
    }

    /** Filament color for the days left: past is danger, within 30 days warning. */
    public function expiryColor(): string
    {
        $days = $this->daysLeft();

        return match (true) {
            $this->status === 'cancelled' || $days === null => 'gray',
            $days < 0 => 'danger',
            $days <= 30 => 'warning',
            default => 'success',
        };
    }

    public function isRenewable(): bool
    {
        return isset(self::TERM_MONTHS[$this->term]);
    }

    /** The expiry one term after the current one (or after today, when it has none). */
    public function nextExpiry(): ?Carbon
    {
        $months = self::TERM_MONTHS[$this->term] ?? null;

        return $months ? ($this->expires_on ?? now())->copy()->addMonthsNoOverflow($months) : null;
    }

    /** "$120.00 a year", "$6.00 a month for 25", or the amount alone on a domain. */
    public function costLine(): ?string
    {
        if ($this->cost === null) {
            return null;
        }
        if ($this->kind === 'domain') {
            return '$'.number_format((float) $this->cost, 2);
        }
        $per = match ($this->term) {
            'month' => ' a month', 'year' => ' a year', '2_years' => ' every 2 years', '3_years' => ' every 3 years', 'one_time' => ' once', default => '',
        };

        return '$'.number_format((float) $this->cost, 2).$per.($this->quantity ? ' for '.number_format($this->quantity) : '');
    }

    /** @return list<string> */
    public function hostnameList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $this->hostnames))));
    }

    /** Whether the check found an expiry more than a day away from the recorded one. */
    public function disagrees(): bool
    {
        return $this->found_expires_on !== null && ($this->expires_on === null || abs($this->expires_on->diffInDays($this->found_expires_on)) > 1);
    }
}
