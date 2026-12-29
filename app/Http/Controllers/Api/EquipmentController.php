<?php

namespace App\Http\Controllers\Api;

use App\Assets\AssetCondition;
use App\Assets\AssetStatus;
use App\Assets\Custody;
use App\Assets\DisposalMethod;
use App\Assets\DisposeAsset;
use App\Assets\MacAddress;
use App\Assets\SaveAsset;
use App\Assets\Unreturned;
use App\Features\Feature;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\AssetResource;
use App\Http\Resources\CustodyResource;
use App\Models\Asset;
use App\Models\AssetCustody;
use App\Models\AssetMacAddress;
use App\Models\AssetTagSeries;
use App\Models\AssetType;
use App\Models\Cluster;
use App\Models\Department;
use App\Models\DeviceModel;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Room;
use App\Models\Status;
use App\Models\Vendor;
use App\Models\WarrantyContract;
use App\Support\PublicIds;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Equipment: the list with the app's filters, a record, its custody, what has not
 * come back, and the writes, each through the class the screens use (SaveAsset, Custody, DisposeAsset) with the token
 * as the actor. Network fields (ports, power, rack placement) are under Infrastructure.
 *
 * @group Assets
 *
 * @subgroup Equipment
 *
 * @subgroupDescription Laptops, desktops, docks, monitors, printers and the rest: the list, a record and its custody, adding and editing, assigning and lending, checking in, moving and disposing. Network fields (ports, power, rack placement) are under Infrastructure.
 */
class EquipmentController extends ApiController
{
    /** Plain fields: the API's name to SaveAsset's. */
    private const FIELDS = [
        'name' => 'name', 'asset_tag' => 'asset_tag', 'serial_number' => 'serial_number', 'model' => 'model', 'condition' => 'condition',
        'is_loaner' => 'is_loaner', 'purchased_on' => 'purchased_at', 'end_of_life_on' => 'end_of_life_on', 'purchase_price' => 'purchase_price',
        'order_number' => 'order_number', 'warranty_expires_on' => 'warranty_expires_at', 'specs' => 'specs', 'identifiers' => 'identifiers',
        'custom' => 'custom', 'notes' => 'notes',
    ];

    /** References by public id: the API's name to SaveAsset's key and the model it names. */
    private const REFERENCES = [
        'type' => ['asset_type_id', AssetType::class], 'make' => ['manufacturer_id', Manufacturer::class], 'status' => ['status_id', Status::class],
        'location' => ['location_id', Location::class], 'room' => ['room_id', Room::class], 'department' => ['department_id', Department::class],
        'vendor' => ['vendor_id', Vendor::class], 'warranty_contract' => ['warranty_contract_id', WarrantyContract::class],
        'cluster' => ['cluster_id', Cluster::class],
    ];

    /** What ?include= accepts on a record. Only custody is expanded; the others are always in the record. */
    private const INCLUDES = ['custody', 'custom', 'specs', 'identifiers', 'rack'];

    /**
     * List equipment
     *
     * Disposed equipment is left out unless asked for. Needs `assets.view`.
     *
     * @queryParam type string A type's id. Example: :type
     * @queryParam make string A make's id. No-example
     * @queryParam location string Example: :location
     * @queryParam department string No-example
     * @queryParam status string A status's id. No-example
     * @queryParam holder string An employee's id, or nobody. Example: nobody
     * @queryParam loaner boolean Loaners only, or none. No-example
     * @queryParam overdue boolean Loans past their due date. No-example
     * @queryParam unprinted boolean Tagged equipment whose label was never printed. No-example
     * @queryParam warranty_contract string No-example
     * @queryParam disposed string false by default, true for disposed only, all for both. Example: false
     * @queryParam rack_role string A rack role, such as core; needs network.view and the plan's network documentation. No-example
     * @queryParam search string Matches the asset tag, serial number, name or model, or a MAC address in any format (AA:BB:CC:DD:EE:FF, AA-BB-CC-DD-EE-FF, AABBCCDDEEFF). Example: SIT
     * @queryParam include string custody adds every holding. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\AssetResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'type' => ['sometimes', 'string'], 'make' => ['sometimes', 'string'], 'location' => ['sometimes', 'string'], 'department' => ['sometimes', 'string'],
            'status' => ['sometimes', 'string'], 'holder' => ['sometimes', 'string'], 'warranty_contract' => ['sometimes', 'string'],
            'loaner' => ['sometimes', 'in:true,false,1,0'], 'overdue' => ['sometimes', 'in:true,false,1,0'], 'unprinted' => ['sometimes', 'in:true,false,1,0'],
            'disposed' => ['sometimes', 'in:true,false,1,0,all'], 'rack_role' => ['sometimes', Rule::in(array_keys(Asset::RACK_ROLES))],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        if ($request->has('rack_role') && ($refused = $this->networkRefusal($request)) !== null) {
            return $refused;
        }

        $query = Asset::query();
        foreach (['type' => [AssetType::class, 'asset_type_id'], 'make' => [Manufacturer::class, 'manufacturer_id'], 'location' => [Location::class, 'location_id'],
            'status' => [Status::class, 'status_id'], 'warranty_contract' => [WarrantyContract::class, 'warranty_contract_id']] as $filter => [$model, $column]) {
            if ($request->filled($filter)) {
                $query->where($column, PublicIds::key($model, $request->query($filter)) ?? 0);
            }
        }
        if ($request->filled('department')) {
            $query->inDepartment(PublicIds::key(Department::class, $request->query('department')) ?? 0);
        }
        if ($request->filled('holder')) {
            $holder = $request->query('holder');
            $holder === 'nobody'
                ? $query->whereDoesntHave('custody', fn (Builder $q) => $q->whereNull('ended_at')->whereNotNull('employee_id'))
                : $query->whereHas('custody', fn (Builder $q) => $q->whereNull('ended_at')->where('employee_id', PublicIds::key(Employee::class, $holder) ?? 0));
        }
        if ($request->has('loaner')) {
            $query->where('is_loaner', $this->flag($request, 'loaner'));
        }
        if ($this->flag($request, 'overdue')) {
            $query->overdueLoans();
        }
        if ($this->flag($request, 'unprinted')) {
            $query->whereNotNull('asset_tag')->where('asset_tag', '!=', '')->whereNull('label_printed_at');
        }
        match ((string) $request->query('disposed', 'false')) {
            'true', '1' => $query->where('status', AssetStatus::Disposed->value),
            'all' => null,
            default => $query->active(),
        };
        if ($request->filled('rack_role')) {
            $query->where('rack_role', $request->query('rack_role'));
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $digits = MacAddress::digits($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('asset_tag', 'like', $like)->orWhere('serial_number', 'like', $like)
                ->orWhere('name', 'like', $like)->orWhere('model', 'like', $like)
                ->when($digits !== null, fn (Builder $q) => $q->orWhereIn('id', AssetMacAddress::query()->where('address', $digits)->select('asset_id'))));
        }

        return $this->list($request, $query, AssetResource::class, ['custody']);
    }

    /**
     * List equipment not returned
     *
     * Held by someone who has left, a loan past due, or on an open offboarding checklist. Needs `assets.view`.
     *
     * @queryParam reason string Any of left, overdue, offboarding, comma separated. Example: left,overdue
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\AssetResource
     */
    public function unreturned(Request $request): JsonResponse
    {
        $reasons = array_values(array_filter(explode(',', (string) $request->query('reason', ''))));
        Validator::make(['reason' => $reasons], ['reason.*' => [Rule::in(array_keys(Unreturned::REASONS))]],
            ['reason.*.in' => 'Each reason is one of: '.implode(', ', array_keys(Unreturned::REASONS)).'.'])->validate();

        return $this->list($request, Unreturned::query($reasons), AssetResource::class, ['custody']);
    }

    /**
     * Get equipment
     *
     * Needs `assets.view`.
     *
     * @queryParam include string custody adds every holding. No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function show(Request $request, string $asset): JsonResponse
    {
        return $this->equipment($request, $this->find(Asset::class, $asset));
    }

    /**
     * List its custody
     *
     * Every holding, newest first, with the accessories that went out with it and what came back missing. One list, not
     * paged. Needs `assets.view`.
     *
     * @apiResourceCollection App\Http\Resources\CustodyResource unpaged
     */
    public function custody(Request $request, string $asset): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $holdings = AssetCustody::where('asset_id', $asset->getKey())->orderByDesc('id')->get();

        return CustodyResource::collection(CustodyResource::load($holdings))->response();
    }

    /**
     * Add equipment
     *
     * Counts against the plan's equipment limit. A token for all clients names the client. Needs `assets.create`.
     *
     * @bodyParam type string required An equipment type's id. Example: :type
     * @bodyParam name string A name of its own. Example: Front desk PC
     * @bodyParam asset_tag string A typed tag; or use tag_series on a create. No-example
     * @bodyParam serial_number string Example: 5CG1234XYZ
     * @bodyParam make string A make's id. No-example
     * @bodyParam model string Example: EliteBook 840 G10
     * @bodyParam device_model string A device library entry's id. No-example
     * @bodyParam status string A status's id; a change moves custody as in the app. No-example
     * @bodyParam condition string new, good, fair or poor. Example: good
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam room string A room's id. No-example
     * @bodyParam cluster string For a server or storage with a hypervisor (specs.hypervisor): the cluster it is a host in, a cluster's id. No-example
     * @bodyParam department string A department's id. No-example
     * @bodyParam is_loaner boolean Example: false
     * @bodyParam purchased_on string YYYY-MM-DD. Example: 2026-09-14
     * @bodyParam end_of_life_on string YYYY-MM-DD. No-example
     * @bodyParam purchase_price number Example: 1249.00
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam warranty_contract string A warranty contract's id. No-example
     * @bodyParam order_number string No-example
     * @bodyParam warranty_expires_on string YYYY-MM-DD. No-example
     * @bodyParam specs object The type's spec fields, by key. A mac_address here is added when the equipment does not have it, removing none. No-example
     * @bodyParam identifiers object The make's identifier fields, by key. No-example
     * @bodyParam custom object Custom fields, by key. No-example
     * @bodyParam notes string No-example
     * @bodyParam mac_addresses object[] Its MAC addresses. No-example
     * @bodyParam mac_addresses[].address string required 12 hexadecimal digits in any format, stored as AA:BB:CC:DD:EE:FF; on no other equipment of the client. No-example
     * @bodyParam mac_addresses[].label string Up to 60 characters, such as Wi-Fi, Ethernet or iDRAC. No-example
     * @bodyParam tag_series string Takes the next tag from this series. No-example
     * @bodyParam assign_to string Hands it to this employee at once; needs assets.assign. No-example
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\AssetResource
     */
    public function store(Request $request, SaveAsset $save): JsonResponse
    {
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::REFERENCES), 'device_model', 'tag_series', 'assign_to', 'mac_addresses']);
        $this->requireClient();
        $this->shape($body, creating: true);
        $token = $this->token($request);

        $series = $this->resolve(AssetTagSeries::query()->active(), $body['tag_series'] ?? null, 'tag_series');
        $assignTo = $this->resolve(Employee::query()->current(), $body['assign_to'] ?? null, 'assign_to');
        if ($assignTo !== null && ! $token->can('assets.assign')) {
            return AuthenticateApiToken::lacks($request, 'assets.assign');
        }
        $entry = $this->resolve(DeviceModel::query()->visibleTo(), $body['device_model'] ?? null, 'device_model');

        $asset = $this->named($this->names(), fn () => $save($token, null, $this->data($body, null), $series, $entry, $assignTo));

        return $this->equipment($request, $asset->fresh(), 201);
    }

    /**
     * Edit equipment
     *
     * Only the fields sent change. Disposed equipment is a 409. Needs `assets.update`.
     *
     * @bodyParam type string An equipment type's id. No-example
     * @bodyParam name string A name of its own. Example: Front desk PC
     * @bodyParam asset_tag string A typed tag. No-example
     * @bodyParam tag_series string Gives the equipment the next tag from this series, replacing the tag it has. A typed asset_tag wins over it. No-example
     * @bodyParam serial_number string Example: 5CG1234XYZ
     * @bodyParam make string A make's id. No-example
     * @bodyParam model string Example: EliteBook 840 G10
     * @bodyParam device_model string A device library entry's id. No-example
     * @bodyParam status string A status's id; a change moves custody as in the app. No-example
     * @bodyParam condition string new, good, fair or poor. Example: good
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam room string A room's id. No-example
     * @bodyParam cluster string For a server or storage with a hypervisor (specs.hypervisor): the cluster it is a host in, a cluster's id. No-example
     * @bodyParam department string A department's id. No-example
     * @bodyParam is_loaner boolean Example: false
     * @bodyParam purchased_on string YYYY-MM-DD. Example: 2026-09-14
     * @bodyParam end_of_life_on string YYYY-MM-DD. No-example
     * @bodyParam purchase_price number Example: 1249.00
     * @bodyParam vendor string A vendor's id. Example: :vendor
     * @bodyParam warranty_contract string A warranty contract's id. No-example
     * @bodyParam order_number string No-example
     * @bodyParam warranty_expires_on string YYYY-MM-DD. No-example
     * @bodyParam specs object The type's spec fields, by key. A mac_address here is added when the equipment does not have it, removing none. No-example
     * @bodyParam identifiers object The make's identifier fields, by key. No-example
     * @bodyParam custom object Custom fields, by key. No-example
     * @bodyParam notes string No-example
     * @bodyParam mac_addresses object[] The whole list of MAC addresses: one with an id is changed, one without is added, and those left out are removed; null or an empty list removes them all. Left out, the list stays as it is. No-example
     * @bodyParam mac_addresses[].id string The id of the MAC address it changes. No-example
     * @bodyParam mac_addresses[].address string required 12 hexadecimal digits in any format, stored as AA:BB:CC:DD:EE:FF; on no other equipment of the client. No-example
     * @bodyParam mac_addresses[].label string Up to 60 characters, such as Wi-Fi, Ethernet or iDRAC. No-example
     * @bodyParam mac_addresses[].port string The id of one of this equipment's own ports, or null for none. Left out, the port stays as it is. No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function update(Request $request, string $asset, SaveAsset $save): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::REFERENCES), 'device_model', 'tag_series', 'mac_addresses']);
        $this->shape($body, creating: false);
        $series = $this->resolve(AssetTagSeries::query()->active(), $body['tag_series'] ?? null, 'tag_series');

        // The library entry is kept unless the body changes it, as the form keeps the one chosen.
        $entry = array_key_exists('device_model', $body)
            ? $this->resolve(DeviceModel::query()->visibleTo(), $body['device_model'], 'device_model')
            : ($asset->device_model_id ? DeviceModel::find($asset->device_model_id) : null);

        $this->named($this->names(), fn () => $save($this->token($request), $asset, $this->data($body, $asset), $series, $entry));

        return $this->equipment($request, $asset->fresh());
    }

    /**
     * Hand it out
     *
     * To someone current at its client. due_back_on makes it a loan. assigned_on is the day it was assigned, when that
     * was earlier: not in the future, not before it was last checked in, and not before its current holder got it.
     * Needs `assets.assign`.
     *
     * @bodyParam employee string required The employee's id. Example: :employee
     * @bodyParam note string No-example
     * @bodyParam accessories string[] What went with it. Example: ["Charger", "Dock"]
     * @bodyParam due_back_on string YYYY-MM-DD, today or later. No-example
     * @bodyParam assigned_on string YYYY-MM-DD, today or earlier, in the company's time zone. Empty means now. No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function assign(Request $request, string $asset, Custody $custody): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['employee', 'note', 'accessories', 'due_back_on', 'assigned_on']);
        Validator::make($body, [
            'employee' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:65535'],
            'accessories' => ['nullable', 'array'],
            'accessories.*' => ['string', 'max:100'],
            'due_back_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.AssetCustody::today()],
            'assigned_on' => ['nullable', 'string'],
        ], [], ['due_back_on' => 'due back'])->validate();
        $this->refuseDisposed($asset);
        $employee = $this->resolve(Employee::query()->current(), $body['employee'], 'employee');

        $custody->assign($asset, $employee, $this->token($request), $body['note'] ?? null, $body['accessories'] ?? [], $body['due_back_on'] ?? null, filled($body['assigned_on'] ?? null) ? $body['assigned_on'] : null);

        return $this->equipment($request, $asset->fresh());
    }

    /**
     * Check it in
     *
     * Checks it in so it is Available again. returned lists the accessories that came back; anything that went out with
     * it and not listed is recorded as missing. Needs `assets.assign`.
     *
     * @bodyParam note string No-example
     * @bodyParam condition string new, good, fair or poor. Example: good
     * @bodyParam location string Where it is now. Example: :location
     * @bodyParam returned string[] Example: ["Charger"]
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function checkIn(Request $request, string $asset, Custody $custody): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['note', 'condition', 'location', 'returned']);
        Validator::make($body, [
            'note' => ['nullable', 'string', 'max:65535'],
            'condition' => ['nullable', Rule::enum(AssetCondition::class)],
            'location' => ['nullable', 'string'],
            'returned' => ['nullable', 'array'],
            'returned.*' => ['string', 'max:100'],
        ])->validate();
        $this->refuseDisposed($asset);
        if ($asset->status !== AssetStatus::Assigned) {
            throw new Conflict('This equipment is not assigned to anyone.');
        }

        $custody->checkIn(
            $asset,
            $this->token($request),
            $body['note'] ?? null,
            isset($body['condition']) ? AssetCondition::from($body['condition']) : null,
            $this->resolve(Location::class, $body['location'] ?? null, 'location'),
            array_key_exists('returned', $body) ? ($body['returned'] ?? []) : null,
        );

        return $this->equipment($request, $asset->fresh());
    }

    /**
     * Move it
     *
     * A new status, location or both; whoever holds it keeps it. location null takes it off any location. Needs
     * `assets.assign`.
     *
     * @bodyParam status string A status's id. No-example
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function move(Request $request, string $asset, Custody $custody): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['status', 'location', 'note']);
        Validator::make($body, [
            'status' => ['nullable', 'string'],
            'location' => ['nullable', 'string'],
            'note' => ['nullable', 'string', 'max:65535'],
        ])->validate();

        $custody->relocate(
            $asset,
            $this->token($request),
            $this->resolve(Status::class, $body['status'] ?? null, 'status'),
            $this->resolve(Location::class, $body['location'] ?? null, 'location'),
            array_key_exists('location', $body) && $body['location'] === null,
            $body['note'] ?? null,
        );

        return $this->equipment($request, $asset->fresh());
    }

    /**
     * Dispose of it
     *
     * Final: its custody closes and it can never be made active again. Needs `assets.dispose`.
     *
     * @bodyParam method string required decommissioned, surplus, recycled, scrapped, sold or donated. Example: recycled
     * @bodyParam reference string A certificate or receipt number. No-example
     * @bodyParam vendor string A vendor's id. No-example
     * @bodyParam sanitized_on string YYYY-MM-DD the drive was wiped. No-example
     * @bodyParam sanitization_method string No-example
     * @bodyParam note string No-example
     *
     * @apiResource App\Http\Resources\AssetResource
     */
    public function dispose(Request $request, string $asset, DisposeAsset $dispose): JsonResponse
    {
        $asset = $this->find(Asset::class, $asset);
        $this->workIn($asset);
        $body = $this->body($request, ['method', 'reference', 'vendor', 'sanitized_on', 'sanitization_method', 'note']);
        Validator::make($body, [
            'method' => ['required', Rule::enum(DisposalMethod::class)],
            'reference' => ['nullable', 'string', 'max:255'],
            'vendor' => ['nullable', 'string'],
            'sanitized_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AssetCustody::today()],
            'sanitization_method' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:65535'],
        ], [], ['sanitized_on' => 'wiped on'])->validate();

        $dispose(
            $asset,
            DisposalMethod::from($body['method']),
            $this->token($request),
            $body['reference'] ?? null,
            // A day the person picks is read in the company's time zone, stored as UTC.
            isset($body['sanitized_on']) ? Carbon::parse($body['sanitized_on'], app(Tenancy::class)->tenant()->timezone ?: 'UTC')->startOfDay()->utc() : null,
            $body['sanitization_method'] ?? null,
            $body['note'] ?? null,
            $this->key(Vendor::class, $body['vendor'] ?? null, 'vendor'),
        );

        return $this->equipment($request, $asset->fresh());
    }

    private function equipment(Request $request, Asset $asset, int $status = 200): JsonResponse
    {
        $includes = $this->includes($request, self::INCLUDES);
        AssetResource::load($asset, array_values(array_intersect($includes, array_keys(AssetResource::INCLUDES))));

        return (new AssetResource($asset))->response()->setStatusCode($status);
    }

    /** rack_role is a Network field: it needs network.view and the plan's Network. */
    private function networkRefusal(Request $request): ?JsonResponse
    {
        if (! $this->token($request)->can('network.view')) {
            return AuthenticateApiToken::lacks($request, 'network.view');
        }
        if (! app(Tenancy::class)->tenant()->hasFeature(Feature::Network)) {
            return AuthenticateApiToken::error(403, Feature::Network->label().' is not included in this company\'s plan.');
        }

        return null;
    }

    private function refuseDisposed(Asset $asset): void
    {
        if ($asset->isDisposed()) {
            throw new Conflict('This equipment is disposed.');
        }
    }

    /**
     * The body's types, before SaveAsset reads it: text is text, days are YYYY-MM-DD, references are public ids.
     *
     * @param  array<string, mixed>  $body
     */
    private function shape(array $body, bool $creating): void
    {
        $rules = [];
        foreach (['name', 'asset_tag', 'serial_number', 'model', 'order_number', 'notes', 'condition', ...array_keys(self::REFERENCES), 'device_model', 'tag_series', 'assign_to'] as $text) {
            $rules[$text] = ['nullable', 'string'];
        }
        foreach (['purchased_on', 'end_of_life_on', 'warranty_expires_on'] as $day) {
            $rules[$day] = ['nullable', 'date_format:Y-m-d'];
        }
        foreach (['specs', 'identifiers', 'custom'] as $object) {
            $rules[$object] = ['nullable', 'array'];
        }
        $rules['mac_addresses'] = ['nullable', 'array'];
        $rules['mac_addresses.*'] = ['array'];
        foreach (['id', 'label', 'port'] as $text) {
            $rules["mac_addresses.*.{$text}"] = ['nullable', 'string'];
        }
        $rules['mac_addresses.*.address'] = ['required', 'string'];
        $rules['is_loaner'] = ['boolean'];
        $rules['purchase_price'] = ['nullable', 'numeric'];
        if ($creating) {
            $rules['type'] = ['required', 'string'];
        }

        Validator::make($body, $rules)->validate();
    }

    /**
     * The body as SaveAsset takes it: its field names, references as keys resolved inside the company and client, and
     * each MAC address's port as the number of one of this equipment's own ports.
     *
     * @param  array<string, mixed>  $body
     * @param  Asset|null  $asset  the equipment edited, null on an add
     * @return array<string, mixed>
     *
     * @throws ValidationException when a reference or a MAC address's port is not found
     */
    private function data(array $body, ?Asset $asset): array
    {
        $data = [];
        foreach (self::FIELDS as $field => $column) {
            if (array_key_exists($field, $body)) {
                $data[$column] = $body[$field];
            }
        }
        foreach (self::REFERENCES as $field => [$column, $model]) {
            if (array_key_exists($field, $body)) {
                $data[$column] = $this->key($model, $body[$field], $field);
            }
        }
        if (array_key_exists('mac_addresses', $body)) {
            $data['mac_addresses'] = $body['mac_addresses'] ?? [];
            foreach ($data['mac_addresses'] as $i => $row) {
                if (filled($row['port'] ?? null)) {
                    $port = $asset?->ports()->where('public_id', $row['port'])->first()
                        ?? throw ValidationException::withMessages(["mac_addresses.{$i}.port" => ['Pick one of this equipment\'s ports.']]);
                    $data['mac_addresses'][$i]['port'] = $port->number;
                }
            }
        }

        return $data;
    }

    /** @return array<string, string> SaveAsset's field names to the API's, for its validation errors */
    private function names(): array
    {
        return [...array_flip(self::FIELDS), ...collect(self::REFERENCES)->mapWithKeys(fn (array $ref, string $field) => [$ref[0] => $field])->all()];
    }
}
