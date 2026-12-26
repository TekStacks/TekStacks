<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\IncomingUpdateResource;
use App\Imports\ApplyIncomingUpdate;
use App\Imports\RecordTypes;
use App\Imports\Sources;
use App\Models\ImportBatch;
use App\Models\IncomingUpdate;
use App\Models\Organization;
use App\Tenancy\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Incoming updates: the new records, changed fields, employees to mark as left and services to cancel that sources
 * proposed, listed, applied and rejected through ApplyIncomingUpdate with the token as the actor, as on the Incoming
 * updates screen. Only the record types the token may see are found. A spreadsheet import is started only in TekStacks.
 *
 * @group Imports
 *
 * @subgroup Incoming updates
 *
 * @subgroupDescription The new records and changed fields that sources propose, each old value beside the new, waiting for someone to apply or reject them. A full sync also proposes marking as left each employee, and canceling each service, it no longer sends (kind `status`), which is never applied automatically. Applying writes the record as the token, with the same checks as the record's form. Spreadsheet imports are started in TekStacks.
 */
class IncomingUpdateController extends ApiController
{
    /**
     * List incoming updates
     *
     * Every state, unless `state` names one; only the record types the token can see. Needs `incoming.review`.
     *
     * @queryParam state string pending, failed, applied or rejected. No-example
     * @queryParam source string The source's key, such as spreadsheet. No-example
     * @queryParam record_type string The record type, such as assets, employees or locations. No-example
     * @queryParam kind string new, changed or status (an employee or service a full sync no longer sends, to mark as left or to cancel). No-example
     * @queryParam batch string The id of the import or sync they came in (`imb_...`). No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @response {"data":[{"id":"inc_Qm7Tz2KpWx","object":"incoming_update","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"source":"spreadsheet","source_name":"Spreadsheet","record_type":"locations","kind":"changed","state":"pending","reason":null,"values":{"city":{"old":"Peoria","new":"Bloomington"}},"record":{"id":"loc_Hk2Wq8RtLm","name":"West Branch"},"batch":"imb_Rt5Wm2KqLp","needs_client":false,"resolved_by":null,"resolved_at":null,"created_at":"2026-12-22T14:03:00Z","updated_at":"2026-12-22T14:03:00Z"}],"has_more":false,"links":{"next":null,"prev":null}}
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'state' => ['sometimes', Rule::in([IncomingUpdate::PENDING, IncomingUpdate::FAILED, IncomingUpdate::APPLIED, IncomingUpdate::REJECTED])],
            'source' => ['sometimes', Rule::in(array_keys(app(Sources::class)->all()))],
            'record_type' => ['sometimes', 'string', 'max:40'],
            'kind' => ['sometimes', 'string', 'max:20'],
            'batch' => ['sometimes', 'string', 'max:40'],
        ]);
        $query = $this->updates($request);
        foreach (['state', 'source', 'record_type', 'kind'] as $filter) {
            $query->when($request->filled($filter), fn (Builder $q) => $q->where($filter, $request->query($filter)));
        }
        if ($request->filled('batch')) {
            $query->whereIn('import_batch_id', ImportBatch::withoutGlobalScope(OrganizationScope::class)->where('public_id', $request->query('batch'))->select('id'));
        }

        return $this->list($request, $query, IncomingUpdateResource::class);
    }

    /**
     * Get an incoming update
     *
     * Needs `incoming.review` and the permission to see its record type.
     *
     * @response {"data":{"id":"inc_Qm7Tz2KpWx","object":"incoming_update","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"source":"spreadsheet","source_name":"Spreadsheet","record_type":"locations","kind":"changed","state":"pending","reason":null,"values":{"city":{"old":"Peoria","new":"Bloomington"}},"record":{"id":"loc_Hk2Wq8RtLm","name":"West Branch"},"batch":"imb_Rt5Wm2KqLp","needs_client":false,"resolved_by":null,"resolved_at":null,"created_at":"2026-12-22T14:03:00Z","updated_at":"2026-12-22T14:03:00Z"}}
     */
    public function show(Request $request, string $update): JsonResponse
    {
        return $this->one($request, $this->find($this->updates($request), $update), IncomingUpdateResource::class);
    }

    /**
     * Apply an incoming update
     *
     * Writes the record through its form's checks, as the token: a new record needs the permission to add one, a change
     * the permission to edit it. A refusal (403 or 422) leaves it waiting with `reason` set. One that came through a
     * connection tied to no client (`needs_client`) is seen only by a token for all clients, which names the client to
     * apply it in; if that client already has the record, its changes then wait there for review. 409 once it is
     * applied or rejected. Needs `incoming.review`.
     *
     * @bodyParam in_client string The client to apply it in, for one with `needs_client`. Example: :client
     *
     * @response {"data":{"id":"inc_Qm7Tz2KpWx","object":"incoming_update","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"source":"spreadsheet","source_name":"Spreadsheet","record_type":"locations","kind":"changed","state":"applied","reason":null,"values":{"city":{"old":"Peoria","new":"Bloomington"}},"record":{"id":"loc_Hk2Wq8RtLm","name":"West Branch"},"batch":"imb_Rt5Wm2KqLp","needs_client":false,"resolved_by":"API token RMM sync","resolved_at":"2026-12-22T15:10:00Z","created_at":"2026-12-22T14:03:00Z","updated_at":"2026-12-22T15:10:00Z"}}
     */
    public function apply(Request $request, string $update, ApplyIncomingUpdate $applier): JsonResponse
    {
        $body = $this->body($request, ['in_client']);
        $found = $this->find($this->updates($request), $update);
        $client = $this->resolve(Organization::class, $body['in_client'] ?? null, 'in_client');

        $this->named(['client' => 'in_client'], fn () => $applier->apply($this->token($request), $found, $client));

        return $this->one($request, $found->fresh(), IncomingUpdateResource::class);
    }

    /**
     * Reject an incoming update
     *
     * Nothing is written to its record, and its source does not propose the same values for the record again. 409 once
     * it is applied or rejected. Needs `incoming.review`.
     *
     * @response {"data":{"id":"inc_Qm7Tz2KpWx","object":"incoming_update","client":{"id":"org_Lp4Xq9WmRt","name":"Summit IT"},"source":"spreadsheet","source_name":"Spreadsheet","record_type":"locations","kind":"changed","state":"rejected","reason":null,"values":{"city":{"old":"Peoria","new":"Bloomington"}},"record":{"id":"loc_Hk2Wq8RtLm","name":"West Branch"},"batch":"imb_Rt5Wm2KqLp","needs_client":false,"resolved_by":"API token RMM sync","resolved_at":"2026-12-22T15:10:00Z","created_at":"2026-12-22T14:03:00Z","updated_at":"2026-12-22T15:10:00Z"}}
     */
    public function reject(Request $request, string $update, ApplyIncomingUpdate $applier): JsonResponse
    {
        $this->body($request, []);
        $found = $this->find($this->updates($request), $update);

        $applier->reject($this->token($request), $found);

        return $this->one($request, $found->fresh(), IncomingUpdateResource::class);
    }

    /** @return Builder<IncomingUpdate> the updates of the record types the token may see */
    private function updates(Request $request): Builder
    {
        return IncomingUpdate::query()->whereIn('record_type', RecordTypes::viewableBy($this->token($request)));
    }
}
