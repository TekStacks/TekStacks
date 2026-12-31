<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\ApiToken;
use App\Models\DocPage;
use App\Models\DocPageRevision;
use App\Models\DocSpace;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way a documentation page is written: the page and a revision of what was saved, together. Nothing is ever
 * lost to an edit. Each write needs docs.manage and the plan's documentation, and refuses the company's own pages and
 * spaces from inside a client; $by is the user the page and revision are
 * recorded against. An API token records no user: its name leads the revision's note instead.
 *
 * A page's space: a page with a parent is in the parent's space, and every page below a page follows it, in the same
 * write. $space puts a page without a parent in one; null keeps the space it has, and puts a new page in General; false
 * leaves a new page in no space, and the caller must then put it in one. A space's home page stays at the top of its
 * space and is never archived.
 *
 * $pinned pins or unpins it, as pin() does; null keeps the flag it has. $sort is its place among its space's pinned
 * pages, never in the tree: there a page that is new, or joins another level, takes its A to Z place, and keeps it until
 * reorder() gives it another. $position gives a page its place in the tree instead, and moves no other page.
 */
class SavePage
{
    public function __invoke(?Actor $actor, DocPage $page, string $title, ?string $body, ?DocPage $parent, ?User $by, ?int $sort = null, ?string $note = null, ?bool $pinned = null, DocSpace|false|null $space = null, ?int $position = null): DocPage
    {
        self::authorize($actor, $page, $parent, $space ?: null);
        $general = $space !== false;
        $space = $space ?: null;
        if ($parent !== null && $page->exists && $page->containsPage($parent)) {
            throw ValidationException::withMessages(['parent' => 'A page cannot sit under itself or one of its own pages.']);
        }
        $organizationId = $page->organization_id ?? app(Tenancy::class)->organization()->getKey();
        if ($parent === null && $space !== null && (int) $space->organization_id !== (int) $organizationId) {
            throw ValidationException::withMessages(['space' => 'That space belongs to another client.']);
        }
        if (($parent !== null || ($space !== null && (int) $space->getKey() !== (int) $page->space_id)) && $page->isHome()) {
            throw self::homeStays();
        }

        $note = ApiToken::noteFor($actor, $note);

        return DB::transaction(function () use ($actor, $page, $title, $body, $parent, $by, $sort, $note, $pinned, $space, $general, $position, $organizationId) {
            $page->fill(['title' => trim($title), 'body' => $body, 'sort' => $sort ?? $page->sort ?? 0]);
            $page->parent()->associate($parent);
            $page->created_by_user_id ??= $by?->getKey();
            $page->updated_by_user_id = $by?->getKey();
            if ($pinned !== null) {
                $page->pinned = $pinned;
            }
            if ($parent !== null) {
                $page->organization_id = $parent->organization_id;
                $page->space_id = $parent->space_id;
            } else {
                $page->space_id = $space?->getKey() ?? $page->space_id ?? ($general ? app(Spaces::class)->general($actor, $organizationId, $by)->getKey() : null);
            }

            // The first page of a new space is its home page: position 0, above every other page.
            $home = $parent === null && $space !== null && $space->home_page_id === null;
            if ($position !== null) {
                $page->position = $position;
            } elseif (! $home && (! $page->exists || $page->isDirty(['parent_id', 'space_id']))) {
                self::place($page);
            }

            $changed = ! $page->exists || $page->isDirty(['title', 'body']);
            $page->save();

            if ($changed) {
                $revision = new DocPageRevision(['title' => $page->title, 'body' => $page->body, 'note' => $note]);
                $revision->page()->associate($page);
                $revision->tenant_id = $page->tenant_id;
                $revision->user()->associate($by);
                $revision->save();
            }
            self::carryBelow($page);

            return $page;
        });
    }

    /**
     * Gives $page its A to Z place on the level it is joining: after the last page there that sorts before it, wherever
     * someone arranged that page, else first. Every other page keeps its order. The pages it pushes down are not audited
     * and keep their updated time.
     */
    private static function place(DocPage $page): void
    {
        $organizationId = $page->organization_id ?? app(Tenancy::class)->organization()->getKey();
        $pages = fn () => DocPage::withoutGlobalScope(OrganizationScope::class)->whereKeyNot($page->getKey());
        $level = fn () => $pages()->where('organization_id', $organizationId)->where('parent_id', $page->parent_id)
            ->when($page->parent_id === null, fn ($q) => $q->where('space_id', $page->space_id));

        $after = (int) $level()->where('title', '<=', $page->title)->max('position');
        $before = $level()->where('position', '>', $after)->min('position');
        // Between those two, the last page of any level that sorts before it, so lists that mix levels stay A to Z too.
        $after = max($after, (int) $pages()->where('title', '<=', $page->title)->where('position', '>', $after)
            ->when($before !== null, fn ($q) => $q->where('position', '<', $before))->max('position'));

        if ($page->position !== $after + 1) {
            $page->position = $after + 1;
            $pages()->where('position', '>', $after)->toBase()->increment('position');
        }
    }

    /** Puts every page below $page in $page's space, each saved on its own so the audit log has every move. */
    private static function carryBelow(DocPage $page): void
    {
        $ids = [$page->getKey()];
        while ($ids !== []) {
            $below = DocPage::withoutGlobalScope(OrganizationScope::class)->whereIn('parent_id', $ids)->get();
            $below->each(function (DocPage $child) use ($page) {
                $child->space_id = $page->space_id;
                if ($child->isDirty()) {
                    $child->save();
                }
            });
            $ids = $below->modelKeys();
        }
    }

    /**
     * Puts a page, with every page below it, under $parent (null is the top of its space), right before $before, or
     * last on that level when null. A page already there is left as it is. Not an edit, so no revision, and the pages it
     * pushes down are not audited.
     *
     * @throws ValidationException when $parent is the page, below it, in another space or archived over an active page,
     *                             $before is on another level or is the home page, or $page is the home page
     */
    public function reorder(?Actor $actor, DocPage $page, ?DocPage $parent, ?DocPage $before = null): DocPage
    {
        self::authorize($actor, $page, $parent);
        self::refuseUnder($page, $parent);
        if ($parent !== null && ($parent->organization_id !== $page->organization_id || $parent->space_id !== $page->space_id)) {
            throw ValidationException::withMessages(['parent' => 'A page can only be dragged within its own space.']);
        }

        // A page under an archived page shows at the top of its space, so it counts as one of the pages there. The
        // home page is above them all.
        $level = fn () => DocPage::withoutGlobalScope(OrganizationScope::class)->whereKeyNot($page->getKey())
            ->where('organization_id', $page->organization_id)->where('space_id', $page->space_id)->whereNotIn('id', DocSpace::withoutGlobalScope(OrganizationScope::class)->whereNotNull('home_page_id')->select('home_page_id'))
            ->where(fn ($q) => $parent !== null ? $q->where('parent_id', $parent->getKey()) : $q->whereNull('parent_id')
                ->orWhereIn('parent_id', DocPage::withoutGlobalScope(OrganizationScope::class)->whereNotNull('archived_at')->select('id')));
        if ($before !== null && ! $level()->whereKey($before->getKey())->exists()) {
            throw ValidationException::withMessages(['before' => 'The page tree has changed. Reload the page and drag it again.']);
        }

        $next = $level()->where('position', '>', $page->position)->orderBy('position')->first();
        if ($page->parent_id === $parent?->getKey() && $next?->getKey() === $before?->getKey()) {
            return $page;
        }

        return DB::transaction(function () use ($page, $parent, $before, $level) {
            $page->parent()->associate($parent);
            $page->position = $before?->position ?? (int) $level()->max('position') + 1;
            DocPage::withoutGlobalScope(OrganizationScope::class)->whereKeyNot($page->getKey())
                ->where('position', '>=', $page->position)->toBase()->increment('position');
            $page->save();

            return $page;
        });
    }

    /**
     * Sends a page, with every page below it, to $space: under $parent there, or to the top when null. It takes its A to
     * Z place on that level. A page already there is left as it is. Not an edit, so no revision.
     *
     * @throws ValidationException when $page is a home page, $parent is the page, below it, in another space or archived
     *                             over an active page, or $space is another client's or either space is archived
     */
    public function moveTo(?Actor $actor, DocPage $page, DocSpace $space, ?DocPage $parent = null): DocPage
    {
        self::authorize($actor, $page, $space, $parent);
        self::refuseUnder($page, $parent);
        if ((int) $space->organization_id !== (int) $page->organization_id) {
            throw ValidationException::withMessages(['space' => 'That space belongs to another client.']);
        }
        if ($page->space->archived_at !== null) {
            throw ValidationException::withMessages(['space' => 'Its space is archived. Restore the space first.']);
        }
        if ($space->archived_at !== null) {
            throw ValidationException::withMessages(['space' => 'That space is archived. Restore it first.']);
        }
        if ($parent !== null && $parent->space_id !== $space->getKey()) {
            throw ValidationException::withMessages(['parent' => 'That page is in another space.']);
        }
        if ($page->space_id === $space->getKey() && $page->parent_id === $parent?->getKey()) {
            return $page;
        }

        return DB::transaction(function () use ($page, $space, $parent) {
            $page->space()->associate($space);
            $page->parent()->associate($parent);
            self::place($page);
            $page->save();
            self::carryBelow($page);

            return $page;
        });
    }

    public function restore(?Actor $actor, DocPage $page, DocPageRevision $revision, ?User $by): DocPage
    {
        abort_unless((int) $revision->doc_page_id === (int) $page->getKey(), 404);

        return $this($actor, $page, $revision->title, $revision->body, $page->parent, $by, note: 'Restored from '.$revision->created_at->local()->format('M j, g:i A'));
    }

    /**
     * Takes a page out of the library and search, or puts it back. Its history is kept either way. A package that keeps
     * columns of its own on the page clears them in the same save from a saving listener.
     *
     * @throws ValidationException when $page is a home page, or comes back while its space is archived
     */
    public function archive(?Actor $actor, DocPage $page, bool $archived = true): DocPage
    {
        self::authorize($actor, $page);
        if ($archived && $page->isHome()) {
            throw ValidationException::withMessages(['page' => "A space's home page cannot be archived."]);
        }
        if (! $archived && $page->space?->archived_at !== null) {
            throw ValidationException::withMessages(['page' => 'Its space is archived. Restore the space first.']);
        }

        $page->forceFill(['archived_at' => $archived ? now() : null, 'archived_with_space' => false])->save();

        return $page;
    }

    /**
     * Archives every active page of $space, its home page too, or puts back the ones this archived. Each page is saved on
     * its own, so listeners run and the audit log has every page.
     */
    public function archiveWithSpace(?Actor $actor, DocSpace $space, bool $archived = true): void
    {
        self::authorize($actor, $space);
        $pages = DocPage::withoutGlobalScope(OrganizationScope::class)->where('space_id', $space->getKey())
            ->when($archived, fn ($q) => $q->active(), fn ($q) => $q->where('archived_with_space', true))->lazyById();

        foreach ($pages as $page) {
            $page->forceFill(['archived_at' => $archived ? now() : null, 'archived_with_space' => $archived])->save();
        }
    }

    /**
     * Pins a page to its space's home page for everyone who reads it, or unpins it. Archiving keeps the flag, so a
     * restored page is listed there again.
     */
    public function pin(?Actor $actor, DocPage $page, bool $pinned = true): DocPage
    {
        self::authorize($actor, $page);

        $page->forceFill(['pinned' => $pinned])->save();

        return $page;
    }

    /** Refuses a new place for a home page, and one under $page itself, a page below it, or an archived page. */
    private static function refuseUnder(DocPage $page, ?DocPage $parent): void
    {
        if ($page->isHome()) {
            throw self::homeStays();
        }
        if ($parent !== null && $page->containsPage($parent)) {
            throw ValidationException::withMessages(['parent' => 'A page cannot sit under itself or one of its own pages.']);
        }
        if ($parent?->archived_at !== null && $page->archived_at === null) {
            throw ValidationException::withMessages(['parent' => 'An archived page takes no pages. Unarchive it first.']);
        }
    }

    private static function homeStays(): ValidationException
    {
        return ValidationException::withMessages(['parent' => "A space's home page stays at the top of its space."]);
    }

    /**
     * The check before every documentation write: the plan, the permission, and that none of $records, null ones aside, is
     * the company's own while a client is being worked in.
     */
    public static function authorize(?Actor $actor, DocSpace|DocPage|null ...$records): void
    {
        Authorize::to($actor, 'docs.manage', Feature::Documentation);
        foreach (array_filter($records) as $record) {
            $record->assertWritableHere();
        }
    }
}
