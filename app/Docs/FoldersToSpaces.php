<?php

namespace App\Docs;

use App\Models\DocPage;
use App\Models\DocPageRevision;
use App\Models\DocSpace;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns the current company's documentation folders into spaces. Each top level folder becomes a space with a home page,
 * each deeper folder a page with no text that holds what the folder held, above the pages beside it. Pages in no folder
 * go to their client's General space, and so does a page under another client's page, at the top. Every page keeps its
 * text, order, pin, archived state and last change. A company that already has a space is left alone.
 */
class FoldersToSpaces
{
    /**
     * @param  Collection<int, object{id: int, parent_id: ?int, organization_id: int, name: string, updated_at: mixed}>  $folders  every folder of the company, A to Z
     * @param  array<int, int>  $folderOf  the folder id of each page in one, by page id
     */
    public function __invoke(Collection $folders, array $folderOf): void
    {
        $tenantId = app(Tenancy::class)->tenant()->getKey();
        if (DocSpace::withoutGlobalScope(OrganizationScope::class)->exists()) {
            return;
        }

        DB::transaction(function () use ($tenantId, $folders, $folderOf) {
            [$top, $deeper] = $folders->partition(fn (object $folder) => $folder->parent_id === null);

            // The first positions go to the pages made from deeper folders, A to Z.
            DB::table('doc_pages')->where('tenant_id', $tenantId)->increment('position', $deeper->count());
            $pages = DocPage::withoutGlobalScope(OrganizationScope::class)
                ->get(['id', 'public_id', 'tenant_id', 'organization_id', 'space_id', 'parent_id', 'title', 'updated_at'])->keyBy('id');

            /** @var array<int, array{space: DocSpace, page: ?DocPage}> $places where the pages of each folder go, by folder id */
            $places = [];
            foreach ($top as $folder) {
                $places[$folder->id] = ['space' => $this->space($folder->organization_id, $folder->name, $folder->updated_at), 'page' => null];
            }
            $this->sections($deeper->values(), $places);

            /** @var array<int, DocSpace> $general by organization id */
            $general = [];
            $moves = [];
            foreach ($top as $folder) {
                if (mb_strtolower($folder->name) === mb_strtolower(Spaces::GENERAL)) {
                    $general[$folder->organization_id] = $places[$folder->id]['space'];
                }
            }

            foreach ($pages as $page) {
                // The page's top page, as far up as the pages are of its own client.
                $root = $page;
                while ($root->parent_id !== null && $pages[$root->parent_id]->organization_id === $root->organization_id) {
                    $root = $pages[$root->parent_id];
                }
                $place = $root->parent_id === null && isset($folderOf[$root->getKey()]) ? $places[$folderOf[$root->getKey()]] : ['page' => null, 'space' => $general[$root->organization_id]
                    ??= $this->space($root->organization_id, Spaces::GENERAL, $pages->where('organization_id', $root->organization_id)->max('updated_at'))];
                $moves[] = [$page, ['space_id' => $place['space']->getKey(), 'parent_id' => $page->is($root) ? $place['page']?->getKey() : $page->parent_id]];
            }
            // Only after every page has its place, since a page's top page is found through its parents.
            foreach ($moves as [$page, $to]) {
                $page->timestamps = false;
                $page->forceFill($to)->save();
            }
        });
    }

    /**
     * Makes a page of each folder, under the page of the folder it is in, and adds it to $places.
     *
     * @param  Collection<int, object>  $folders  every folder below the top level, A to Z
     * @param  array<int, array{space: DocSpace, page: ?DocPage}>  $places
     */
    private function sections(Collection $folders, array &$places): void
    {
        $byParent = $folders->map(fn (object $folder, int $i) => [$folder, $i + 1])->groupBy(fn (array $entry) => $entry[0]->parent_id);
        for ($open = array_keys($places); $open !== [];) {
            $parent = array_shift($open);
            foreach ($byParent[$parent] ?? [] as [$folder, $position]) {
                $page = $this->page($places[$parent]['space'], $folder->name, $folder->updated_at, [
                    'parent_id' => $places[$parent]['page']?->getKey(), 'position' => $position,
                ]);
                $places[$folder->id] = ['space' => $places[$parent]['space'], 'page' => $page];
                $open[] = $folder->id;
            }
        }
    }

    private function space(int $organizationId, string $name, mixed $changed): DocSpace
    {
        $space = (new DocSpace)->forceFill(['organization_id' => $organizationId, 'name' => $name, 'created_at' => $changed, 'updated_at' => $changed]);
        $space->timestamps = false;
        $space->save();
        $space->homePage()->associate($this->page($space, $name, $changed));
        $space->save();

        return $space;
    }

    /** A page with no text, with the revision every page starts with. */
    private function page(DocSpace $space, string $title, mixed $changed, array $attributes = []): DocPage
    {
        $page = (new DocPage)->forceFill([...$attributes, 'organization_id' => $space->organization_id, 'space_id' => $space->getKey(), 'title' => $title,
            'created_at' => $changed, 'updated_at' => $changed]);
        $page->timestamps = false;
        $page->save();

        $revision = new DocPageRevision(['title' => $title]);
        $revision->page()->associate($page);
        $revision->tenant_id = $page->tenant_id;
        $revision->save();

        return $page;
    }
}
