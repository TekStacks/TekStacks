<?php

namespace App\Models;

use App\Audit\Audited;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A documentation folder: a named group in one client's library that holds pages and other folders, and
 * stays when empty. No body, no revisions, never in the knowledge base. Written through App\Docs\Folders.
 */
class DocFolder extends Model
{
    use Audited;
    use BelongsToOrganization;
    use HasPublicId;

    public const PUBLIC_ID_PREFIX = 'fdr';

    protected $fillable = ['name'];

    /** @return BelongsTo<DocFolder, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(DocFolder::class, 'parent_id');
    }

    /**
     * This folder and the folders above it, top first: the start of a page's breadcrumb and the folders the tree opens.
     *
     * @return list<DocFolder>
     */
    public function lineage(): array
    {
        $chain = [$this];
        $seen = [$this->getKey() => true];
        for ($parent = $this->parent; $parent !== null && ! isset($seen[$parent->getKey()]); $parent = $parent->parent) {
            $seen[$parent->getKey()] = true;
            array_unshift($chain, $parent);
        }

        return $chain;
    }

    /** Its path from the top, as the API and MCP carry it: "Windows Procedures/Disks". */
    public function path(): string
    {
        return implode('/', array_map(fn (DocFolder $folder) => $folder->name, $this->lineage()));
    }

    /**
     * The current client's library as the tree shows it: folders, then pages, each A to Z, at the top and inside every
     * folder. Each folder carries its `folders` and its `pages` (DocPage::tree), so empty folders show too. `pinned` is
     * the Pinned section above them: active pinned pages by sort, then title, archived pages left out even when shown.
     *
     * @return
     *     array{pinned: Collection<int, DocPage>, folders: Collection<int, DocFolder>, pages: Collection<int, DocPage>}
     */
    public static function library(bool $withArchived = false): array
    {
        $pages = DocPage::tree($withArchived)->groupBy(fn (DocPage $p) => $p->folder_id ?? 0);
        $folders = static::query()->orderBy('name')->get(['id', 'public_id', 'organization_id', 'parent_id', 'name']);
        $byParent = $folders->groupBy(fn (DocFolder $f) => $f->parent_id ?? 0);
        $attach = function (DocFolder $folder) use (&$attach, $byParent, $pages) {
            $folder->setRelation('folders', ($byParent[$folder->getKey()] ?? new Collection)->each($attach)->values());
            $folder->setRelation('pages', ($pages[$folder->getKey()] ?? new Collection)->values());
        };

        return [
            'pinned' => DocPage::active()->where('pinned', true)->orderBy('sort')->orderBy('title')->get(['id', 'public_id', 'organization_id', 'title']),
            'folders' => ($byParent[0] ?? new Collection)->each($attach)->values(),
            'pages' => ($pages[0] ?? new Collection)->values(),
        ];
    }

    /**
     * Every folder of the current client (or of $organizationId), as its path ("Windows Procedures / Disks"), A to Z,
     * keyed by public id. $except leaves out a folder and every folder below it, the places it cannot move to.
     *
     * @return array<string, string>
     */
    public static function options(?int $organizationId = null, ?DocFolder $except = null): array
    {
        $folders = static::query()->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))
            ->get(['id', 'public_id', 'parent_id', 'name'])->keyBy('id');
        $excluded = [];
        $path = function (DocFolder $folder) use ($folders, $except, &$excluded): string {
            $names = [$folder->name];
            $seen = [$folder->getKey() => true];
            $start = $folder;
            while ($folder->parent_id !== null && ($folder = $folders->get($folder->parent_id)) !== null && ! isset($seen[$folder->getKey()])) {
                $seen[$folder->getKey()] = true;
                array_unshift($names, $folder->name);
            }
            if ($except !== null && isset($seen[$except->getKey()])) {
                $excluded[$start->public_id] = true;
            }

            return implode(' / ', $names);
        };

        return $folders->mapWithKeys(fn (DocFolder $f) => [$f->public_id => $path($f)])
            ->reject(fn ($name, $publicId) => isset($excluded[$publicId]))->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }
}
