<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\SoftwareResource;
use App\Licenses\Licenses;
use App\Models\Software;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Software: the list and a record with its licenses, adding and editing software,
 * through Licenses with the token as the actor. A license key is never read or written
 * here. Adding a license to it is LicenseController::store.
 *
 * @group Software and renewals
 *
 * @subgroup Software
 *
 * @subgroupDescription Software, the licenses bought for it and the seats given out. A license key is never read or written through the API.
 */
class SoftwareController extends ApiController
{
    private const FIELDS = ['name' => 'name', 'publisher' => 'publisher', 'category' => 'category', 'notes' => 'notes'];

    /**
     * List software
     *
     * Needs `licenses.view` and the plan's Software and licenses.
     *
     * @queryParam category string No-example
     * @queryParam search string Matches the name or publisher. No-example
     * @queryParam include string licenses. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\SoftwareResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, ['category' => ['sometimes', Rule::in(array_keys(Software::CATEGORIES))], 'search' => ['sometimes', 'string', 'max:100']]);
        $query = Software::query()->when($request->filled('category'), fn (Builder $q) => $q->where('category', $request->query('category')));
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('publisher', 'like', $like));
        }

        return $this->list($request, $query, SoftwareResource::class, ['licenses']);
    }

    /**
     * Get software
     *
     * Needs `licenses.view` and the plan's Software and licenses.
     *
     * @queryParam include string licenses. No-example
     *
     * @apiResource App\Http\Resources\SoftwareResource
     */
    public function show(Request $request, string $software): JsonResponse
    {
        return $this->one($request, $this->find(Software::class, $software), SoftwareResource::class, ['licenses']);
    }

    /**
     * Add software
     *
     * Needs `licenses.manage` and the plan's Software and licenses.
     *
     * @bodyParam name string required Example: Microsoft 365 Business Premium
     * @bodyParam publisher string Example: Microsoft
     * @bodyParam category string No-example
     * @bodyParam notes string No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\SoftwareResource
     */
    public function store(Request $request, Licenses $licenses): JsonResponse
    {
        $body = $this->body($request, array_keys(self::FIELDS));
        $this->requireClient();
        $software = $licenses->addSoftware($this->token($request), $this->translate($body, self::FIELDS));

        return $this->one($request, $software->fresh(), SoftwareResource::class, status: 201);
    }

    /**
     * Edit software
     *
     * Only the fields sent change. Needs `licenses.manage` and the plan's Software and licenses.
     *
     * @bodyParam name string No-example
     * @bodyParam publisher string No-example
     * @bodyParam category string No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\SoftwareResource
     */
    public function update(Request $request, string $software, Licenses $licenses): JsonResponse
    {
        $software = $this->find(Software::class, $software);
        $this->workIn($software);
        $body = $this->body($request, array_keys(self::FIELDS));
        $licenses->saveSoftware($this->token($request), $software, $this->translate($body, self::FIELDS));

        return $this->one($request, $software->fresh(), SoftwareResource::class);
    }
}
