<?php

namespace App\Models;

use App\Audit\Audited;
use App\Tenancy\Concerns\BelongsToOrganization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a pre-printed batch handed to a person, such as one sheet of ten.
 * Their add equipment form shows what they have left. It guides, it does
 * not restrict: anyone can still use any tag in the batch.
 */
class AssetTagRange extends Model
{
    use Audited;
    use BelongsToOrganization;

    protected $fillable = ['asset_tag_series_id', 'user_id', 'first_number', 'last_number', 'note'];

    protected function casts(): array
    {
        return [
            'first_number' => 'integer',
            'last_number' => 'integer',
        ];
    }

    /** @return BelongsTo<AssetTagSeries, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(AssetTagSeries::class, 'asset_tag_series_id')->withoutGlobalScope(OrganizationScope::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function size(): int
    {
        return $this->last_number - $this->first_number + 1;
    }

    public function contains(int $number): bool
    {
        return $number >= $this->first_number && $number <= $this->last_number;
    }

    public function left(): int
    {
        return $this->size() - count(array_filter($this->series->usedNumbers(), fn (int $n) => $this->contains($n)));
    }

    /** "IT-00101 to IT-00110" */
    public function label(): string
    {
        return $this->series->format($this->first_number).' to '.$this->series->format($this->last_number);
    }
}
