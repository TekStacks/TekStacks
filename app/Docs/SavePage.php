<?php

namespace App\Docs;

use App\Auth\Actor;
use App\Features\Feature;
use App\Models\ApiToken;
use App\Models\DocFolder;
use App\Models\DocPage;
use App\Models\DocPageRevision;
use App\Models\User;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way a documentation page is written: the page and a revision of what was saved, together. Nothing is ever
 * lost to an edit. Each write needs docs.manage and the plan's documentation; $by is the user the page and revision are
 * recorded against. An API token records no user: its name leads the revision's note instead.
 *
 * A page's folder: $folder puts it in one, null at the top level, and false (the default) keeps the folder it has. A
 * page with a parent always takes the parent's folder, and every page below a page follows it, in the same write.
 * $pinned pins or unpins it, as pin() does; null keeps the flag it has. $sort is its place in the Pinned section.
 */
class SavePage
{
    public function __invoke(?Actor $actor, DocPage $page, string $title, ?string $body, ?DocPage $parent, ?User $by, ?int $sort = null, ?string $note = null, DocFolder|false|null $folder = false, ?bool $pinned = null): DocPage
    {
        self::authorize($actor);
        if ($parent !== null && $page->exists && $page->containsPage($parent)) {
            throw ValidationException::withMessages(['parent' => 'A page cannot sit under itself or one of its own pages.']);
        }
        if ($parent === null && $folder instanceof DocFolder) {
            $tenancy = app(Tenancy::class);
            $organizationId = $page->organization_id ?? ($tenancy->viewingAllOrganizations() ? $folder->organization_id : $tenancy->organization()->getKey());
            if ((int) $folder->organization_id !== (int) $organizationId) {
                throw ValidationException::withMessages(['folder' => 'That folder belongs to another client.']);
            }
        }

        $note = ApiToken::noteFor($actor, $note);

        return DB::transaction(function () use ($page, $title, $body, $parent, $by, $sort, $note, $folder, $pinned) {
            $page->fill(['title' => trim($title), 'body' => $body, 'sort' => $sort ?? $page->sort ?? 0]);
            $page->parent()->associate($parent);
            $page->created_by_user_id ??= $by?->getKey();
            $page->updated_by_user_id = $by?->getKey();
            if ($pinned !== null) {
                $page->pinned = $pinned;
            }
            if ($parent !== null) {
                $page->organization_id = $parent->organization_id;
                $page->folder_id = $parent->folder_id;
            } elseif ($folder !== false) {
                $page->organization_id ??= $folder?->organization_id;
                $page->folder_id = $folder?->getKey();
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
            self::carryFolder($page);

            return $page;
        });
    }

    /** Puts every page below $page in $page's folder, each saved on its own so the audit log has every move. */
    private static function carryFolder(DocPage $page): void
    {
        $ids = [$page->getKey()];
        while ($ids !== []) {
            $below = DocPage::withoutGlobalScope(OrganizationScope::class)->whereIn('parent_id', $ids)->get();
            $below->each(function (DocPage $child) use ($page) {
                if ($child->folder_id !== $page->folder_id) {
                    $child->forceFill(['folder_id' => $page->folder_id])->save();
                }
            });
            $ids = $below->modelKeys();
        }
    }

    /**
     * The Move action: puts a top page in $folder, or at the top level when null, with every page below it, in one
     * write. Not an edit, so no revision. A subpage follows its top page and is refused here.
     */
    public function move(?Actor $actor, DocPage $page, ?DocFolder $folder): DocPage
    {
        self::authorize($actor);
        if ($page->parent_id !== null) {
            throw ValidationException::withMessages(['folder' => 'A subpage is in the folder of the page it is under. Move that page instead.']);
        }
        if ($folder !== null && (int) $folder->organization_id !== (int) $page->organization_id) {
            throw ValidationException::withMessages(['folder' => 'That folder belongs to another client.']);
        }

        return DB::transaction(function () use ($page, $folder) {
            $page->folder()->associate($folder);
            $page->save();
            self::carryFolder($page);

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
     */
    public function archive(?Actor $actor, DocPage $page, bool $archived = true): DocPage
    {
        self::authorize($actor);

        $page->forceFill(['archived_at' => $archived ? now() : null])->save();

        return $page;
    }

    /**
     * Pins a page to the tree's Pinned section for everyone in its client, or unpins it. Archiving keeps the flag, so a
     * restored page returns to Pinned.
     */
    public function pin(?Actor $actor, DocPage $page, bool $pinned = true): DocPage
    {
        self::authorize($actor);

        $page->forceFill(['pinned' => $pinned])->save();

        return $page;
    }

    public static function authorize(?Actor $actor): void
    {
        Authorize::to($actor, 'docs.manage', Feature::Documentation);
    }
}
