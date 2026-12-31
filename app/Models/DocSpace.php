<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\ReadableInClients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A documentation space: a section of one client's documentation with its own page tree and home page. Written through
 * App\Docs\Spaces. Archived, never deleted.
 */
class DocSpace extends Model
{
    use Audited;
    use HasPublicId;
    use ReadableInClients;

    public const PUBLIC_ID_PREFIX = 'spc';

    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'sort' => 'integer'];
    }

    /** Its name, with the company's when a client reads it from the company: "Network (Summit IT)". */
    public function label(): string
    {
        $owner = $this->readFrom();

        return $owner === null ? $this->name : "{$this->name} ({$owner->name})";
    }

    /** @return BelongsTo<DocPage, $this> */
    public function homePage(): BelongsTo
    {
        return $this->belongsTo(DocPage::class, 'home_page_id');
    }

    /** @return HasMany<DocPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(DocPage::class, 'space_id');
    }

    /** @return HasMany<DocPage, $this> the active pages pinned to its home page, in their own order */
    public function pinnedPages(): HasMany
    {
        return $this->pages()->active()->where('pinned', true)->whereKeyNot($this->home_page_id)->orderBy('sort')->orderBy('title');
    }

    /** @return HasMany<DocSpaceStar, $this> */
    public function stars(): HasMany
    {
        return $this->hasMany(DocSpaceStar::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** The order everyone in the client shares. */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('name');
    }
}
