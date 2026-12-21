<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A run of asset tags: prefix, zero padded number, suffix, within a range.
 * IT-00042-NY is prefix "IT-", padding 5, suffix "-NY".
 *
 * Numbered series are handed out by App\Assets\TagAllocator, which prints
 * labels for them. Pre-printed series are labels bought from a vendor (a roll
 * or a stack of sheets): TekStacks never generates from them, it checks a
 * scanned tag is in range and counts what is left.
 */
class AssetTagSeries extends Model
{
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'tgs';

    use Audited;
    use BelongsToOrganization;

    protected $table = 'asset_tag_series';

    public const NUMBERED = 'numbered';

    public const PREPRINTED = 'preprinted';

    protected $fillable = ['name', 'kind', 'prefix', 'suffix', 'padding', 'start_number', 'end_number', 'default_for_user_id'];

    /** @var list<int>|null */
    private ?array $usedNumbers = null;

    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'start_number' => 'integer',
            'end_number' => 'integer',
            'next_number' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AssetTagSeries $series) {
            $series->prefix ??= '';
            $series->suffix ??= '';
            $series->kind ??= self::NUMBERED;
            $series->next_number = $series->start_number ?? 1;
        });
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function scopeNumbered(Builder $query): void
    {
        $query->where('kind', self::NUMBERED);
    }

    public function isPreprinted(): bool
    {
        return $this->kind === self::PREPRINTED;
    }

    /** @return HasMany<AssetTagRange, $this> */
    public function ranges(): HasMany
    {
        return $this->hasMany(AssetTagRange::class)->orderBy('first_number');
    }

    /** @return list<int> the numbers of this series' tags already on equipment */
    public function usedNumbers(): array
    {
        return $this->usedNumbers ??= Asset::withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $this->organization_id)->where('asset_tag_series_id', $this->getKey())
            ->pluck('asset_tag')->map(fn ($tag) => $this->numberOf((string) $tag))->filter(fn ($n) => $n !== null)->values()->all();
    }

    public function size(): ?int
    {
        return $this->end_number === null ? null : $this->end_number - $this->start_number + 1;
    }

    /** Tags not on equipment yet, or null for a series with no end. */
    public function left(): ?int
    {
        return $this->size() === null ? null : $this->size() - count($this->usedNumbers());
    }

    /** Under a tenth left, or under ten. */
    public function isRunningLow(): bool
    {
        $left = $this->left();

        return $left !== null && $left > 0 && ($left < 10 || $left < $this->size() / 10);
    }

    /** @return BelongsTo<User, $this> */
    public function defaultFor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_for_user_id');
    }

    public function format(int $number): string
    {
        return $this->prefix.str_pad((string) $number, $this->padding, '0', STR_PAD_LEFT).$this->suffix;
    }

    /** The number in a tag written in this series' format, or null if it is not one. */
    public function numberOf(string $tag): ?int
    {
        $pattern = '/^'.preg_quote($this->prefix, '/').'(\d+)'.preg_quote($this->suffix, '/').'$/i';

        return preg_match($pattern, trim($tag), $m) ? (int) $m[1] : null;
    }

    public function inRange(int $number): bool
    {
        return $number >= $this->start_number && ($this->end_number === null || $number <= $this->end_number);
    }

    public function isUsedUp(): bool
    {
        return $this->isPreprinted()
            ? $this->left() === 0
            : $this->end_number !== null && $this->next_number > $this->end_number;
    }

    public function preview(): string
    {
        return $this->isUsedUp() ? 'Used up' : $this->format($this->next_number);
    }
}
