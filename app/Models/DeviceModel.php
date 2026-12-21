<?php

namespace App\Models;

use App\Assets\TypeSpecs;
use App\Audit\Audited;
use App\Catalog\Library;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A known device in the platform catalog: a make and model with the details the
 * app uses, such as rack height and port runs. Platform data, owned by no company; community until three companies
 * confirm it, then verified. One a company adds is that company's own until a site admin lets it into the library.
 */
class DeviceModel extends Model
{
    use Audited;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'dvm';

    /** Companies that must confirm an entry before it is verified. */
    public const QUORUM = 3;

    /**
     * In the library; the adding company's own; waiting for a Manager at the company; waiting for TekStacks; or turned
     * down.
     */
    public const LISTED = 'listed';

    public const PRIVATE = 'private';

    public const PENDING = 'pending';

    public const SUBMITTED = 'submitted';

    public const REJECTED = 'rejected';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'port_runs' => 'array', 'specs' => 'array', 'full_depth' => 'boolean', 'u_height' => 'float', 'weight_kg' => 'float', 'verified_at' => 'datetime', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'review_abuse' => 'boolean', 'listed_at' => 'datetime'];
    }

    /** @return HasMany<DeviceModelImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(DeviceModelImage::class);
    }

    /** @return BelongsTo<DeviceModel, $this> */
    public function possibleDuplicateOf(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'possible_duplicate_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /**
     * The company that added it, for site admins only; other companies never see who.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'added_by_company_id');
    }

    /**
     * What a company sees, as the bound device library says (App\Catalog\Library): on tekstacks.com the library and
     * its own entries not in it, in the core only its own. With no company given, the current one.
     *
     * @param  Builder<DeviceModel>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Tenant $tenant = null): void
    {
        $tenant ??= app(Tenancy::class)->initialized() ? app(Tenancy::class)->tenant() : null;
        $query->where(fn (Builder $q) => app(Library::class)->visible($q, $tenant));
    }

    /** How long an entry counts as new in the library. */
    public const NEW_FOR_DAYS = 30;

    /**
     * Joined the library in the last 30 days: let in by a site admin, or brought by a library update after the first
     * import.
     *
     * @param  Builder<DeviceModel>  $query
     */
    public function scopeNewlyListed(Builder $query): void
    {
        $query->where('library_status', self::LISTED)->where('listed_at', '>=', now()->subDays(self::NEW_FOR_DAYS));
    }

    public function isListed(): bool
    {
        return $this->library_status === self::LISTED;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** "TP-Link TL-SG3428XMP" */
    public function label(): string
    {
        return trim($this->make.' '.$this->model);
    }

    /**
     * What a person checks: type details (a camera's shape, power, lenses), rack size only for something that goes in a
     * rack (depth means nothing without a height), ports and power. @return list<string>
     */
    public function facts(): array
    {
        return array_values(array_filter([
            ...collect($this->specs ?? [])->map(fn ($value, $key) => isset(TypeSpecs::for($this->type_key)[$key])
                ? TypeSpecs::for($this->type_key)[$key].': '.TypeSpecs::display($key, $value) : null)->values()->all(),
            $this->u_height > 0 ? rtrim(rtrim(number_format($this->u_height, 1), '0'), '.').'U'.($this->full_depth === null ? '' : ($this->full_depth ? ', full depth' : ', half depth')) : null,
            $this->portSummary(),
            $this->poe_budget_w ? $this->poe_budget_w.' W PoE budget' : null,
            $this->typical_draw_w ? 'typically '.$this->typical_draw_w.' W' : null,
            $this->max_draw_w ? 'up to '.$this->max_draw_w.' W' : null,
        ]));
    }

    /** "28 ports: 24 RJ45 1G PoE+, 4 SFP+ 10G" from the port runs. */
    public function portSummary(): ?string
    {
        $runs = collect($this->port_runs ?? []);
        if ($runs->isEmpty()) {
            return null;
        }
        $parts = $runs->map(fn (array $r) => trim($r['count'].' '.(Port::KINDS[$r['kind']] ?? $r['kind']).' '.($r['speed'] ?? '').' '.(Port::POE[$r['poe'] ?? ''] ?? '')));

        $total = $runs->sum('count');

        return $total.' '.str('port')->plural($total).': '.$parts->join(', ');
    }
}
