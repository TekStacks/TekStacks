<?php

namespace App\Models;

use App\Audit\Audited;
use App\Docs\PageAdditions;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\ReadableInClients;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A documentation page. Pages nest within one space, and a page's space is always its parent's. Saved through App\Docs\SavePage so every save leaves a revision. Archived, never deleted. Columns a package
 * adds to doc_pages are cast as it says (PageAdditions::columns) and written by the package, never through fill().
 */
class DocPage extends Model
{
    use Audited;
    use HasPublicId;
    use ReadableInClients;

    public const PUBLIC_ID_PREFIX = 'doc';

    /**
     * The body lives in revisions, so the page's own activity log entries leave it out. The record of a body change is
     * the new revision's created entry, which holds the whole body.
     */
    protected array $auditExcept = ['body'];

    protected $fillable = ['title', 'body', 'sort'];

    /** As the column defaults, so a new page's audit entries read false rather than nothing. */
    protected $attributes = ['pinned' => false, 'archived_with_space' => false];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'archived_with_space' => 'boolean', 'pinned' => 'boolean', 'sort' => 'integer', 'position' => 'integer', ...app(PageAdditions::class)->columnCasts()];
    }

    /** @return BelongsTo<DocPage, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(DocPage::class, 'parent_id');
    }

    /** @return BelongsTo<DocSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(DocSpace::class, 'space_id');
    }

    /** Whether this is the home page of a space. */
    public function isHome(): bool
    {
        return $this->exists && DocSpace::withoutGlobalScope(OrganizationScope::class)->where('home_page_id', $this->getKey())->exists();
    }

    /** @return HasMany<DocPage, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(DocPage::class, 'parent_id')->orderBy('position')->orderBy('title');
    }

    /** @return HasMany<DocPageRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(DocPageRevision::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * The pages above this one, top first, for the breadcrumb.
     *
     * @return list<DocPage>
     */
    public function ancestors(): array
    {
        $chain = [];
        $seen = [$this->getKey() => true];
        $page = $this->parent;
        while ($page !== null && ! isset($seen[$page->getKey()])) {
            $seen[$page->getKey()] = true;
            array_unshift($chain, $page);
            $page = $page->parent;
        }

        return $chain;
    }

    /** Whether $page is this page or sits anywhere below it, so it cannot become this page's parent. */
    public function containsPage(DocPage $page): bool
    {
        return $page->is($this) || collect($page->ancestors())->contains(fn (DocPage $p) => $p->is($this));
    }

    /**
     * Every active page of $space, or of every space in view when null, as a tree, top level first, each level by
     * `position`, then title. `sort` is not the tree's order.
     *
     * @return Collection<int, DocPage>
     */
    public static function tree(bool $withArchived = false, ?DocSpace $space = null): Collection
    {
        $pages = static::query()->when(! $withArchived, fn ($q) => $q->active())
            ->when($space !== null, fn ($q) => $q->where('space_id', $space->getKey()))->orderBy('position')->orderBy('title')->get(['id', 'public_id', 'organization_id', 'space_id', 'parent_id', 'title', 'sort', 'position', 'archived_at', ...app(PageAdditions::class)->listColumns()]);
        $byParent = $pages->groupBy(fn (DocPage $p) => $p->parent_id ?? 0);
        $attach = function (DocPage $page) use (&$attach, $byParent) {
            $page->setRelation('children', ($byParent[$page->getKey()] ?? new Collection)->each($attach)->values());
        };

        // A page whose parent is archived is shown at the top, so nothing goes missing from the tree.
        $ids = $pages->pluck('id')->flip();

        return $pages->filter(fn (DocPage $p) => $p->parent_id === null || ! isset($ids[$p->parent_id]))->each($attach)->values();
    }
}
