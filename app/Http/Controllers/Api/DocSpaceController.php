<?php

namespace App\Http\Controllers\Api;

use App\Docs\Spaces;
use App\Http\Resources\DocSpaceResource;
use App\Http\Resources\DocSpaceTreeResource;
use App\Models\DocSpace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Documentation spaces: listed, read with their page tree, added, renamed and archived through App\Docs\Spaces with the
 * token as the actor.
 *
 * @group Documentation
 *
 * @subgroup Spaces
 *
 * @subgroupDescription The sections documentation is kept in, such as Network or Onboarding. Each belongs to one client and has a home page and a page tree of its own.
 */
class DocSpaceController extends ApiController
{
    /**
     * List spaces
     *
     * Archived spaces are left out unless asked for. Needs `docs.view` and the plan's Documentation library.
     *
     * @queryParam archived string false by default, true, or all. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\DocSpaceResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['archived' => ['sometimes', 'in:true,false,1,0,all']]);
        $query = match ((string) $request->query('archived', 'false')) {
            'true', '1' => DocSpace::query()->whereNotNull('archived_at'),
            'all' => DocSpace::query(),
            default => DocSpace::active(),
        };

        return $this->list($request, $query, DocSpaceResource::class);
    }

    /**
     * Get a space and its page tree
     *
     * `pages` is the tree in reading order: the home page first, and each page with the pages under it. Archived pages
     * are left out, so an archived space has none. Needs `docs.view` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocSpaceTreeResource
     */
    public function show(Request $request, string $space): JsonResponse
    {
        return $this->one($request, $this->find(DocSpace::class, $space), DocSpaceTreeResource::class);
    }

    /**
     * Add a space
     *
     * It comes with an empty home page of the same name. Needs `docs.manage` and the plan's Documentation library.
     *
     * @bodyParam name string required Up to 255 characters. Example: Network
     * @bodyParam description string What it holds, up to 255 characters. Example: Switches, firewalls and circuits
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\DocSpaceResource
     */
    public function store(Request $request, Spaces $spaces): JsonResponse
    {
        $body = $this->validated($request, creating: true);
        $this->requireClient();

        $space = $spaces->create($this->token($request), $body['name'], $body['description'] ?? null, $this->person($request));

        return $this->one($request, $space->fresh(), DocSpaceResource::class, status: 201);
    }

    /**
     * Rename or describe a space
     *
     * Only the fields sent change. Its home page is renamed with it while the two share a name. Needs `docs.manage` and
     * the plan's Documentation library.
     *
     * @bodyParam name string Up to 255 characters. Example: Network
     * @bodyParam description string What it holds, up to 255 characters; null for none. No-example
     *
     * @apiResource App\Http\Resources\DocSpaceResource
     */
    public function update(Request $request, string $space, Spaces $spaces): JsonResponse
    {
        $space = $this->find(DocSpace::class, $space);
        $this->workIn($space);
        $body = $this->validated($request, creating: false);

        $spaces->update($this->token($request), $space, $body['name'] ?? $space->name,
            array_key_exists('description', $body) ? $body['description'] : $space->description, $this->person($request));

        return $this->one($request, $space->fresh(), DocSpaceResource::class);
    }

    /**
     * Archive a space
     *
     * It leaves the list, and its pages leave the library and search with it. Nothing is deleted, and a person can
     * restore it in TekStacks. Needs `docs.manage` and the plan's Documentation library.
     *
     * @apiResource App\Http\Resources\DocSpaceResource
     */
    public function archive(Request $request, string $space, Spaces $spaces): JsonResponse
    {
        $space = $this->find(DocSpace::class, $space);
        $this->workIn($space);
        $this->body($request, []);
        $spaces->archive($this->token($request), $space);

        return $this->one($request, $space->fresh(), DocSpaceResource::class);
    }

    /** @return array{name?: string, description?: ?string} */
    private function validated(Request $request, bool $creating): array
    {
        return Validator::make($this->body($request, ['name', 'description']), [
            'name' => [...($creating ? [] : ['sometimes']), 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ])->validate();
    }
}
