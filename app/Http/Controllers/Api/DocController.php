<?php

namespace App\Http\Controllers\Api;

use App\Docs\Attachments;
use App\Docs\Folders;
use App\Docs\SavePage;
use App\Docs\Search;
use App\Docs\SearchResult;
use App\Http\Controllers\DocAttachmentController;
use App\Http\Resources\DocAttachmentResource;
use App\Http\Resources\DocPageResource;
use App\Http\Resources\DocRevisionResource;
use App\Models\DocAttachment;
use App\Models\DocFolder;
use App\Models\DocPage;
use App\Models\DocPageRevision;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documentation: the page tree with Markdown bodies, their revisions, writing
 * and restoring pages, archiving them, and their attachments, through SavePage and Attachments with the token as the
 * actor. Nothing is ever lost to an edit: a revision is kept whenever the title or body changes. A token records no
 * user, so its name leads each revision's note.
 *
 * @group Documentation
 *
 * @subgroup Documentation
 *
 * @subgroupDescription The documentation library: pages in a tree, with Markdown bodies, their revisions and attachments. Nothing is lost to an edit: a revision is kept whenever the title or body changes.
 */
class DocController extends ApiController
{
    /** The last page of a search: past it the offset is pointless, and the bound keeps it far inside int range. */
    public const MAX_SEARCH_PAGE = 10000;

    /**
     * List pages
     *
     * Archived pages are left out unless asked for. With search, results page by page rather than by the cursor parameters, and next_page names the next one. Needs `docs.view` and the plan's Documentation library.
     *
     * @queryParam archived string false by default, true, or all. No-example
     * @queryParam parent string A page's id, or none for the top level. No-example
     * @queryParam search string Words that must each appear in the title or body. Results come ranked, limit to a page: the title equal to the search, then titles holding every word, then the rest, most recently updated first within each. No-example
     * @queryParam page integer With search, which page of results, from 1 to 10000. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. Not with search. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. Not with search. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\DocPageResource
     */
    public function index(Request $request, Search $search): JsonResponse
    {
        $this->validateQuery($request, [
            'archived' => ['sometimes', 'in:true,false,1,0,all'], 'parent' => ['sometimes', 'string'], 'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $filters = function (Builder $query) use ($request): void {
            match ((string) $request->query('archived', 'false')) {
                'true', '1' => $query->whereNotNull('archived_at'),
                'all' => null,
                default => $query->whereNull('archived_at'),
            };
            if ($request->filled('parent')) {
                $request->query('parent') === 'none'
                    ? $query->whereNull('parent_id')
                    : $query->where('parent_id', DocPage::where('public_id', $request->query('parent'))->value('id') ?? 0);
            }
        };
        if ($request->filled('search')) {
            return $this->search($request, $filters, $search);
        }
        $query = DocPage::query();
        $filters($query);

        return $this->list($request, $query, DocPageResource::class);
    }

    /**
     * Get a page
     *
     * Needs `docs.view` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocPageResource
     */
    public function show(Request $request, string $doc): JsonResponse
    {
        return $this->one($request, $this->find(DocPage::class, $doc), DocPageResource::class);
    }

    /**
     * List its revisions
     *
     * Needs `docs.view` and the plan's Documentation library.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\DocRevisionResource
     */
    public function revisions(Request $request, string $doc): JsonResponse
    {
        $page = $this->find(DocPage::class, $doc);

        return $this->list($request, DocPageRevision::query()->where('doc_page_id', $page->getKey()), DocRevisionResource::class);
    }

    /**
     * Get a revision
     *
     * Needs `docs.view` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocRevisionResource
     */
    public function revision(Request $request, string $doc, string $revision): JsonResponse
    {
        return $this->one($request, $this->revisionOf($doc, $revision), DocRevisionResource::class);
    }

    /**
     * Add a page
     *
     * Under a parent, it is in the parent's client and folder. Needs `docs.manage` and the plan's Documentation library.
     *
     * @bodyParam title string required Example: Firewall
     * @bodyParam body string Markdown. Example: ## WAN\n\nTwo circuits, failover on the firewall.
     * @bodyParam parent string A page's id; null for the top level. No-example
     * @bodyParam folder string Its folder's path, each level separated by /, matched without case; missing folders are created. Null for the top level. A subpage is in its parent's folder. Example: Windows Procedures/Disks
     * @bodyParam pinned boolean Pinned to the Pinned section for everyone in the client. No-example
     * @bodyParam sort integer Its place in the Pinned section, lower first. No-example
     * @bodyParam note string For the revision. No-example
     * @bodyParam client string The client, for a token for all clients and no parent. Example: :client
     *
     * @apiResource 201 App\Http\Resources\DocPageResource
     */
    public function store(Request $request, SavePage $save, Folders $folders): JsonResponse
    {
        $body = $this->body($request, ['title', 'body', 'parent', 'folder', 'pinned', 'sort', 'note']);
        $this->shape($body, creating: true);
        $parent = $this->resolve(DocPage::query()->whereNull('archived_at'), $body['parent'] ?? null, 'parent');
        $parent === null ? $this->requireClient() : $this->workIn($parent);
        $this->folderFollowsParent($body, $parent);

        $page = DB::transaction(fn () => $save($this->token($request), new DocPage, $body['title'], $body['body'] ?? null, $parent, $this->person($request),
            $body['sort'] ?? null, $body['note'] ?? null, $this->folder($request, $body, $parent, $folders), $this->pinned($body)));

        return $this->one($request, $page->fresh(), DocPageResource::class, status: 201);
    }

    /**
     * Edit a page
     *
     * Only the fields sent change. A revision is kept when the title or body changes. Needs `docs.manage` and the
     * plan's Documentation library.
     *
     * @bodyParam title string No-example
     * @bodyParam body string Markdown. Example: ## WAN\n\nTwo circuits, failover on the firewall.
     * @bodyParam parent string A page's id; null for the top level. No-example
     * @bodyParam folder string Its folder's path, each level separated by /, matched without case; missing folders are created. Null for the top level. A subpage is in its parent's folder. Example: Windows Procedures/Disks
     * @bodyParam pinned boolean Pinned to the Pinned section for everyone in the client. No-example
     * @bodyParam sort integer Its place in the Pinned section, lower first. No-example
     * @bodyParam note string For the revision. No-example
     *
     * @apiResource App\Http\Resources\DocPageResource
     */
    public function update(Request $request, string $doc, SavePage $save, Folders $folders): JsonResponse
    {
        $page = $this->find(DocPage::class, $doc);
        $this->workIn($page);
        $body = $this->body($request, ['title', 'body', 'parent', 'folder', 'pinned', 'sort', 'note']);
        $this->shape($body, creating: false);
        $parent = array_key_exists('parent', $body)
            ? $this->resolve(DocPage::query()->whereNull('archived_at')->where('organization_id', $page->organization_id), $body['parent'], 'parent')
            : $page->parent;
        $this->folderFollowsParent($body, $parent);

        DB::transaction(fn () => $save($this->token($request), $page, $body['title'] ?? $page->title, array_key_exists('body', $body) ? $body['body'] : $page->body,
            $parent, $this->person($request), $body['sort'] ?? null, $body['note'] ?? null, $this->folder($request, $body, $parent, $folders), $this->pinned($body)));

        return $this->one($request, $page->fresh(), DocPageResource::class);
    }

    /**
     * Archive a page
     *
     * Out of the library and search; its history is kept. Needs `docs.manage` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocPageResource
     */
    public function archive(Request $request, string $doc, SavePage $save): JsonResponse
    {
        return $this->setArchived($request, $doc, $save, true);
    }

    /**
     * Unarchive a page
     *
     * Needs `docs.manage` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocPageResource
     */
    public function unarchive(Request $request, string $doc, SavePage $save): JsonResponse
    {
        return $this->setArchived($request, $doc, $save, false);
    }

    /**
     * Restore a revision
     *
     * It becomes current again as a new revision; nothing is lost. Needs `docs.manage` and the plan's Documentation
     * library.
     *
     * @apiResource App\Http\Resources\DocPageResource
     */
    public function restore(Request $request, string $doc, string $revision, SavePage $save): JsonResponse
    {
        $revision = $this->revisionOf($doc, $revision);
        $page = DocPage::findOrFail($revision->doc_page_id);
        $this->workIn($page);
        $this->body($request, []);

        $save->restore($this->token($request), $page, $revision, $this->person($request));

        return $this->one($request, $page->fresh(), DocPageResource::class);
    }

    /**
     * Download an attachment
     *
     * The file itself: an image inline, a PDF as a download. Needs `docs.view` and the plan's Documentation library.
     *
     * @response 200 (binary) The file itself, with its Content-Type.
     */
    public function attachment(Request $request, string $doc, string $attachment): Response
    {
        $page = $this->find(DocPage::class, $doc);
        $attachment = $this->find(DocAttachment::query()->where('organization_id', $page->organization_id), $attachment);

        return (new DocAttachmentController)($attachment);
    }

    /**
     * Upload an attachment
     *
     * As multipart/form-data, in a field named file: PNG, JPEG, GIF, WebP or PDF, within the plan's largest file and
     * storage. meta.markdown is what embeds it in the page. Needs `docs.manage` and the plan's Documentation library.
     *
     * @bodyParam file file required The image or PDF. No-example
     *
     * @apiResource 201 App\Http\Resources\DocAttachmentResource
     *
     * @response 201 {"data":{"id":"att_Hk2Wq8RtLm","object":"doc_attachment","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"name":"rack.png","mime_type":"image/png","size":48213,"uploaded_by":"API token RMM sync","created_at":"2026-10-16T14:03:00Z","updated_at":"2026-10-16T14:03:00Z"},"meta":{"markdown":"![rack.png](/docs/files/att_Hk2Wq8RtLm)"}}
     *
     * @apiResourceAdditional {"meta": {"markdown": "![rack.png](/docs/files/att_Hk2Wq8RtLm)"}}
     */
    public function upload(Request $request, string $doc, Attachments $attachments): JsonResponse
    {
        $page = $this->find(DocPage::class, $doc);
        $this->workIn($page);
        $this->body($request, []);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => ['Attach the file as multipart/form-data, in a field named file.']]);
        }
        $unknown = array_diff(array_keys($request->allFiles()), ['file']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(collect($unknown)->mapWithKeys(fn ($field) => [$field => ['This field is not accepted here.']])->all());
        }

        $token = $this->token($request);
        $attachment = $attachments->store($token, $page, $file, $token);
        $link = route('docs.attachments.show', $attachment, absolute: false);
        $markdown = ($attachment->isImage() ? '!' : '').'['.str_replace([']', '['], '', $attachment->original_name).']('.$link.')';

        return (new DocAttachmentResource(DocAttachmentResource::load($attachment->fresh())))
            ->additional(['meta' => ['markdown' => $markdown]])->response()->setStatusCode(201);
    }

    /**
     * A search through App\Docs\Search, the Documentation screen's: ranked results, limit to a page, paged by `page`
     * rather than a cursor, since they are ordered by rank rather than by id. has_more and next_page say whether there
     * is another, and the links carry `page`.
     *
     * @param  Closure(Builder): void  $filters
     */
    private function search(Request $request, Closure $filters, Search $search): JsonResponse
    {
        $byPage = 'A search pages by page, not by cursor: pass page instead.';
        Validator::make($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_SEARCH_PAGE],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'updated_since' => ['sometimes', 'date'],
            'starting_after' => ['prohibited'],
            'ending_before' => ['prohibited'],
        ], ['starting_after.prohibited' => $byPage, 'ending_before.prohibited' => $byPage])->validate();
        $page = (int) $request->query('page', 1);
        $limit = (int) $request->query('limit', self::DEFAULT_LIMIT);

        $found = $search((string) $request->query('search'), true, $limit, scope: function (Builder $query) use ($request, $filters): void {
            $filters($query);
            if ($request->filled('updated_since')) {
                $query->where('updated_at', '>=', Carbon::parse($request->query('updated_since'))->utc());
            }
        }, offset: ($page - 1) * $limit);
        $pages = new Collection(array_map(fn (SearchResult $result) => $result->page, $found['results']));
        DocPageResource::load($pages);
        $link = fn (int $to) => $request->url().'?'.http_build_query([...$request->query(), 'page' => $to], '', '&', PHP_QUERY_RFC3986);

        return DocPageResource::collection($pages)->additional([
            'has_more' => $found['more'],
            'next_page' => $found['more'] ? $page + 1 : null,
            'links' => ['next' => $found['more'] ? $link($page + 1) : null, 'prev' => $page > 1 ? $link($page - 1) : null],
        ])->response();
    }

    private function setArchived(Request $request, string $doc, SavePage $save, bool $archived): JsonResponse
    {
        $page = $this->find(DocPage::class, $doc);
        $this->workIn($page);
        $this->body($request, []);
        $save->archive($this->token($request), $page, $archived);

        return $this->one($request, $page->fresh(), DocPageResource::class);
    }

    private function revisionOf(string $doc, string $revision): DocPageRevision
    {
        $page = $this->find(DocPage::class, $doc);

        return $this->find(DocPageRevision::query()->where('doc_page_id', $page->getKey()), $revision);
    }

    /**
     * A subpage is in its top page's folder, so with a parent `folder` may only name the parent's folder,
     * as a client sending back what it read does. Checked before anything is written, so no folder is made for nothing.
     *
     * @param  array<string, mixed>  $body
     */
    private function folderFollowsParent(array $body, ?DocPage $parent): void
    {
        if ($parent === null || ! array_key_exists('folder', $body)) {
            return;
        }
        $lower = fn (array $levels) => array_map('mb_strtolower', $levels);
        if ($lower(Folders::levels($body['folder'])) !== $lower(Folders::levels($parent->folder?->path()))) {
            throw ValidationException::withMessages(['folder' => ['A subpage is in the folder of the page it is under. Move that page instead.']]);
        }
    }

    /**
     * The folder SavePage takes: false keeps the page's folder when none is sent, else the path's folder, missing
     * levels created through Folders with the token as the actor. A subpage's folder is its parent's, so nothing is made.
     *
     * @param  array<string, mixed>  $body
     */
    private function folder(Request $request, array $body, ?DocPage $parent, Folders $folders): DocFolder|false|null
    {
        if (! array_key_exists('folder', $body) || $parent !== null) {
            return false;
        }

        return $folders->atPath($this->token($request), $body['folder']);
    }

    /** @param  array<string, mixed>  $body */
    private function pinned(array $body): ?bool
    {
        return array_key_exists('pinned', $body) ? (bool) $body['pinned'] : null;
    }

    /** @param  array<string, mixed>  $body */
    private function shape(array $body, bool $creating): void
    {
        Validator::make($body, [
            'title' => [...($creating ? ['required'] : ['sometimes', 'required']), 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:1000000'],
            'parent' => ['nullable', 'string'],
            'folder' => ['nullable', 'string', 'max:2000'],
            'pinned' => ['sometimes', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();
    }
}
