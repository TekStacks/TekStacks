<?php

namespace App\Http\Controllers\Api;

use App\Features\Feature;
use App\Files\ChunkedUploads;
use App\Files\SaveFile;
use App\Http\Controllers\FileDownloadController;
use App\Http\Resources\FileResource;
use App\Http\Resources\FileVersionResource;
use App\Models\File;
use App\Models\FileVersion;
use App\Writes\Authorize;
use App\Writes\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files: the list, a file and its versions, downloading one, the app's three step upload
 * (start with the size, send 5 MB pieces in order, finish), snippets, archiving, and restoring an old version, through
 * ChunkedUploads and SaveFile with the token as the actor. Never a share link, never deleting content. A
 * token records no user, so its name leads each version's note.
 *
 * @group Documentation
 *
 * @subgroup Files
 *
 * @subgroupDescription Uploads and snippets, their versions, downloading, and the three step upload for files of any size. Share links are not in the API, and nothing is deleted.
 */
class FileController extends ApiController
{
    /**
     * List files
     *
     * Needs `files.view` and the plan's Files and snippets.
     *
     * @queryParam show string current by default, archived, or deleted. No-example
     * @queryParam kind string upload or snippet. No-example
     * @queryParam search string Matches the name or description. No-example
     * @queryParam include string versions. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\FileResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'show' => ['sometimes', Rule::in(['current', 'archived', 'deleted'])], 'kind' => ['sometimes', Rule::in([File::UPLOAD, File::SNIPPET])],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = File::query()->when($request->filled('kind'), fn (Builder $q) => $q->where('kind', $request->query('kind')));
        match ($request->query('show', 'current')) {
            'archived' => $query->whereNotNull('archived_at')->whereNull('content_deleted_at'),
            'deleted' => $query->whereNotNull('content_deleted_at'),
            default => $query->whereNull('archived_at'),
        };
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('description', 'like', $like));
        }

        return $this->list($request, $query, FileResource::class, ['versions']);
    }

    /**
     * Get a file
     *
     * Needs `files.view` and the plan's Files and snippets.
     *
     * @queryParam include string versions. No-example
     *
     * @apiResource App\Http\Resources\FileResource
     */
    public function show(Request $request, string $file): JsonResponse
    {
        return $this->one($request, $this->find(File::class, $file), FileResource::class, ['versions']);
    }

    /**
     * List its versions
     *
     * Newest first. Needs `files.view` and the plan's Files and snippets.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\FileVersionResource
     */
    public function versions(Request $request, string $file): JsonResponse
    {
        $file = $this->find(File::class, $file);

        return $this->list($request, FileVersion::query()->where('file_id', $file->getKey()), FileVersionResource::class);
    }

    /**
     * Download a file
     *
     * The current version, or an older one: an upload's bytes, or a snippet's parts as JSON. A file whose content was
     * deleted is 410. Needs `files.view` and the plan's Files and snippets.
     *
     * @queryParam version string A version's id. No-example
     *
     * @response {"data":{"object":"snippet_content","file":"fil_Tq3Wm8RkZp","version":"fiv_Lm4Xp9WqRt","parts":[{"name":"reset.ps1","language":"powershell","content":"Restart-Service Spooler"}]}}
     */
    public function download(Request $request, string $file): Response
    {
        $file = $this->find(File::class, $file);
        $this->validateQuery($request, ['version' => ['sometimes', 'string']]);
        abort_if($file->isDeleted(), 410, 'This file was deleted.');
        $version = $request->filled('version')
            ? $this->find(FileVersion::query()->where('file_id', $file->getKey()), $request->query('version'))
            : $file->currentVersion;
        abort_if($version === null, 404);

        if ($version->path === null) {
            return response()->json(['data' => [
                'object' => 'snippet_content', 'file' => $file->public_id, 'version' => $version->public_id,
                'parts' => array_map(fn (array $p) => ['name' => $p['name'] ?? null, 'language' => $p['language'] ?? null, 'content' => $p['content'] ?? ''], $version->parts ?? []),
            ]]);
        }

        return FileDownloadController::send($file, $version);
    }

    /**
     * Start an upload
     *
     * Step one of three: the name and the size in bytes, checked against the plan's storage and largest file before
     * anything is sent. Then send the file in pieces of chunk_bytes, in order, and finish. Needs `files.manage` and
     * the plan's Files and snippets.
     *
     * @bodyParam name string required Example: setup.ps1
     * @bodyParam size integer required In bytes. Example: 18342
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @response 201 {"data":{"object":"upload","token":"Wb3Kq9Rt...","chunk_bytes":5242880}}
     */
    public function startUpload(Request $request, ChunkedUploads $uploads): JsonResponse
    {
        $body = $this->body($request, ['name', 'size']);
        Validator::make($body, ['name' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']])->validate();
        $this->requireClient();
        $token = $this->token($request);
        Authorize::to($token, 'files.manage', Feature::Files);

        return response()->json(['data' => ['object' => 'upload', 'token' => $uploads->start($token, $body['name'], (int) $body['size']), 'chunk_bytes' => ChunkedUploads::CHUNK_BYTES]], 201);
    }

    /**
     * Send a piece
     *
     * Step two: piece index, from 0, in order, as the raw request body (application/octet-stream), at most
     * chunk_bytes. Answers with the bytes received so far. Needs `files.manage` and the plan's Files and snippets.
     *
     * @header Content-Type application/octet-stream
     *
     * @response {"data":{"object":"upload","token":"Wb3Kq9Rt...","received":18342}}
     */
    public function chunk(Request $request, string $upload, int $index, ChunkedUploads $uploads): JsonResponse
    {
        $token = $this->token($request);
        Authorize::to($token, 'files.manage', Feature::Files);

        return response()->json(['data' => ['object' => 'upload', 'token' => $upload, 'received' => $uploads->append($token, $upload, $index, (string) $request->getContent())]]);
    }

    /**
     * Finish an upload
     *
     * Step three. With file, the upload becomes a new version of that file; without it, a new file. Needs
     * `files.manage` and the plan's Files and snippets.
     *
     * @bodyParam name string No-example
     * @bodyParam description string No-example
     * @bodyParam note string For the version. No-example
     * @bodyParam file string An upload's id, to add a version to it. No-example
     * @bodyParam client string The client, for a token for all clients and a new file. Example: :client
     *
     * @apiResource 201 App\Http\Resources\FileResource
     */
    public function finishUpload(Request $request, string $upload, ChunkedUploads $uploads, SaveFile $save): JsonResponse
    {
        $body = $this->body($request, ['name', 'description', 'note', 'file']);
        Validator::make($body, [
            'name' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', 'string'],
        ])->validate();
        $existing = $this->resolve(File::query()->where('kind', File::UPLOAD)->whereNull('content_deleted_at'), $body['file'] ?? null, 'file');
        $existing === null ? $this->requireClient() : $this->workIn($existing);
        $token = $this->token($request);

        try {
            $file = $save->upload($token, $existing, $uploads->finish($token, $upload), null, $body['name'] ?? null, $body['description'] ?? null, $body['note'] ?? null);
        } finally {
            $uploads->forget($upload);
        }

        return $this->one($request, $file->fresh(), FileResource::class, status: $existing === null ? 201 : 200);
    }

    /**
     * Add a snippet
     *
     * Needs `files.manage` and the plan's Files and snippets.
     *
     * @bodyParam name string required Example: Map drives
     * @bodyParam parts object[] required Example: [{"name": "map.ps1", "language": "powershell", "content": "net use Z: \\\\files\\share"}]
     * @bodyParam parts[].name string No-example
     * @bodyParam parts[].language string No-example
     * @bodyParam parts[].content string required No-example
     * @bodyParam description string No-example
     * @bodyParam note string For the version. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\FileResource
     */
    public function storeSnippet(Request $request, SaveFile $save): JsonResponse
    {
        $body = $this->body($request, ['name', 'description', 'parts', 'note']);
        $this->snippetShape($body, creating: true);
        $this->requireClient();
        $file = $this->named(['data.parts' => 'parts'], fn () => $save->snippet($this->token($request), null, $body['name'], $body['description'] ?? null, $body['parts'], null, $body['note'] ?? null));

        return $this->one($request, $file->fresh(), FileResource::class, status: 201);
    }

    /**
     * Edit a snippet
     *
     * Only the fields sent change; new parts make a new version, the same parts do not. Needs `files.manage` and the
     * plan's Files and snippets.
     *
     * @bodyParam name string No-example
     * @bodyParam parts object[] No-example
     * @bodyParam description string No-example
     * @bodyParam note string For the version. No-example
     *
     * @apiResource App\Http\Resources\FileResource
     */
    public function updateSnippet(Request $request, string $file, SaveFile $save): JsonResponse
    {
        $file = $this->find(File::query()->where('kind', File::SNIPPET), $file);
        $this->workIn($file);
        $body = $this->body($request, ['name', 'description', 'parts', 'note']);
        $this->snippetShape($body, creating: false);
        $this->refuseDeleted($file);

        $this->named(['data.parts' => 'parts'], fn () => $save->snippet($this->token($request), $file, $body['name'] ?? $file->name,
            array_key_exists('description', $body) ? $body['description'] : $file->description, $body['parts'] ?? ($file->currentVersion?->parts ?? []), null, $body['note'] ?? null));

        return $this->one($request, $file->fresh(), FileResource::class);
    }

    /**
     * Archive a file
     *
     * Out of the list; its content and versions stay. Needs `files.manage` and the plan's Files and snippets.
     *
     * @apiResource App\Http\Resources\FileResource
     */
    public function archive(Request $request, string $file, SaveFile $save): JsonResponse
    {
        return $this->setArchived($request, $file, $save, true);
    }

    /**
     * Unarchive a file
     *
     * Needs `files.manage` and the plan's Files and snippets.
     *
     * @apiResource App\Http\Resources\FileResource
     */
    public function unarchive(Request $request, string $file, SaveFile $save): JsonResponse
    {
        return $this->setArchived($request, $file, $save, false);
    }

    /**
     * Restore a version
     *
     * It becomes current again as a new version; nothing is copied or lost. Needs `files.manage` and the plan's Files
     * and snippets.
     *
     * @apiResource App\Http\Resources\FileResource
     */
    public function restore(Request $request, string $file, string $version, SaveFile $save): JsonResponse
    {
        $file = $this->find(File::class, $file);
        $this->workIn($file);
        $this->body($request, []);
        $this->refuseDeleted($file);
        $version = $this->find(FileVersion::query()->where('file_id', $file->getKey()), $version);

        $save->restore($this->token($request), $file, $version, null);

        return $this->one($request, $file->fresh(), FileResource::class);
    }

    private function setArchived(Request $request, string $file, SaveFile $save, bool $archived): JsonResponse
    {
        $file = $this->find(File::class, $file);
        $this->workIn($file);
        $this->body($request, []);
        $save->archive($this->token($request), $file, $archived);

        return $this->one($request, $file->fresh(), FileResource::class);
    }

    private function refuseDeleted(File $file): void
    {
        if ($file->isDeleted()) {
            throw new Conflict('This file was deleted.');
        }
    }

    /** @param  array<string, mixed>  $body */
    private function snippetShape(array $body, bool $creating): void
    {
        Validator::make($body, [
            'name' => [...($creating ? ['required'] : ['sometimes', 'required']), 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'parts' => [...($creating ? ['required'] : ['sometimes']), 'array', 'min:1', 'max:20'],
            'parts.*' => ['array:name,language,content'],
            'parts.*.name' => ['nullable', 'string', 'max:255'],
            'parts.*.language' => ['nullable', 'string', 'max:40'],
            'parts.*.content' => ['present', 'nullable', 'string'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();
    }
}
