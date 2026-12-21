<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\LicenseResource;
use App\Http\Resources\SeatResource;
use App\Licenses\Licenses;
use App\Licenses\Seats;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Software;
use App\Models\Vendor;
use App\Models\VirtualMachine;
use App\Support\PublicIds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Licenses and their seats: seats used and owned, never the key; adding
 * and editing a license, giving a seat to someone or to equipment, and taking one back, through Licenses and Seats with
 * the token as the actor.
 *
 * @group Software and renewals
 *
 * @subgroup Software
 */
class LicenseController extends ApiController
{
    /** The API's name to the license's column. No key: the body refuses one. */
    private const FIELDS = [
        'name' => 'name', 'kind' => 'kind', 'seats' => 'seats', 'order_number' => 'order_number', 'purchased_on' => 'purchased_on', 'term' => 'term',
        'expires_on' => 'expires_on', 'auto_renew' => 'auto_renew', 'cost' => 'cost', 'status' => 'status', 'notes' => 'notes',
    ];

    private const REFERENCES = ['vendor' => ['vendor_id', Vendor::class]];

    /**
     * List licenses
     *
     * Seats owned and used; never the key. Needs `licenses.view` and the plan's Software and licenses.
     *
     * @queryParam software string Example: :software
     * @queryParam status string active, cancelled, or all (the default). No-example
     * @queryParam kind string user, device or site. No-example
     * @queryParam search string Matches the software, name or order number. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\LicenseResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'software' => ['sometimes', 'string'], 'status' => ['sometimes', Rule::in([...array_keys(License::STATUSES), 'all'])],
            'kind' => ['sometimes', Rule::in(array_keys(License::KINDS))], 'search' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = License::query();
        if ($request->filled('software')) {
            $query->where('software_id', PublicIds::key(Software::class, $request->query('software')) ?? 0);
        }
        if ($request->query('status', 'all') !== 'all') {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('order_number', 'like', $like)
                ->orWhereHas('software', fn (Builder $s) => $s->where('name', 'like', $like)));
        }

        return $this->list($request, $query, LicenseResource::class);
    }

    /**
     * Get a license
     *
     * Needs `licenses.view` and the plan's Software and licenses.
     *
     * @apiResource App\Http\Resources\LicenseResource
     */
    public function show(Request $request, string $license): JsonResponse
    {
        return $this->one($request, $this->find(License::class, $license), LicenseResource::class);
    }

    /**
     * Add a license
     *
     * For this software, in its client. There is no key field. Needs `licenses.manage` and the plan's Software and
     * licenses.
     *
     * @bodyParam kind string required user, device or site. Example: user
     * @bodyParam name string No-example
     * @bodyParam seats integer Seats owned; none for a site license. Example: 25
     * @bodyParam vendor string A vendor's id. No-example
     * @bodyParam order_number string No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam term string month, year, 2_years, 3_years or perpetual. Example: year
     * @bodyParam expires_on string YYYY-MM-DD. No-example
     * @bodyParam auto_renew boolean No-example
     * @bodyParam cost number No-example
     * @bodyParam status string active or cancelled. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource 201 App\Http\Resources\LicenseResource
     */
    public function store(Request $request, string $software, Licenses $licenses): JsonResponse
    {
        $software = $this->find(Software::class, $software);
        $this->workIn($software);
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::REFERENCES)]);
        $license = $this->named(self::apiNames(self::FIELDS, self::REFERENCES), fn () => $licenses->add($this->token($request), $software, $this->data($body)));

        return $this->one($request, $license->fresh(), LicenseResource::class, status: 201);
    }

    /**
     * Edit a license
     *
     * Only the fields sent change. There is no key field. Needs `licenses.manage` and the plan's Software and
     * licenses.
     *
     * @bodyParam kind string user, device or site. No-example
     * @bodyParam name string No-example
     * @bodyParam seats integer Seats owned; none for a site license. Example: 25
     * @bodyParam vendor string A vendor's id. No-example
     * @bodyParam order_number string No-example
     * @bodyParam purchased_on string YYYY-MM-DD. No-example
     * @bodyParam term string month, year, 2_years, 3_years or perpetual. Example: year
     * @bodyParam expires_on string YYYY-MM-DD. No-example
     * @bodyParam auto_renew boolean No-example
     * @bodyParam cost number No-example
     * @bodyParam status string active or cancelled. No-example
     * @bodyParam notes string No-example
     *
     * @apiResource App\Http\Resources\LicenseResource
     */
    public function update(Request $request, string $license, Licenses $licenses): JsonResponse
    {
        $license = $this->find(License::class, $license);
        $this->workIn($license);
        $body = $this->body($request, [...array_keys(self::FIELDS), ...array_keys(self::REFERENCES)]);
        $this->named(self::apiNames(self::FIELDS, self::REFERENCES), fn () => $licenses->save($this->token($request), $license, $this->data($body)));

        return $this->one($request, $license->fresh(), LicenseResource::class);
    }

    /**
     * List its seats
     *
     * Needs `licenses.view` and the plan's Software and licenses.
     *
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\SeatResource
     */
    public function seats(Request $request, string $license): JsonResponse
    {
        $license = $this->find(License::class, $license);

        return $this->list($request, LicenseSeat::query()->where('license_id', $license->getKey()), SeatResource::class);
    }

    /**
     * Give a seat
     *
     * To someone current, or for a Per machine license to equipment or a virtual machine, of the license's client. Going
     * over the seats owned is allowed; meta.over_allocated says so. Needs `licenses.manage` and the plan's Software and
     * licenses.
     *
     * @bodyParam employee string An employee's id, for a Per employee or Site or unlimited license. Example: :employee
     * @bodyParam equipment string Equipment's id, for a Per machine license. No-example
     * @bodyParam virtual_machine string A virtual machine's id, for a Per machine license. No-example
     * @bodyParam note string No-example
     *
     * @apiResource 201 App\Http\Resources\SeatResource
     *
     * @apiResourceAdditional {"meta": {"over_allocated": false}}
     */
    public function give(Request $request, string $license, Seats $seats): JsonResponse
    {
        $license = $this->find(License::class, $license);
        $this->workIn($license);
        $body = $this->body($request, ['employee', 'equipment', 'virtual_machine', 'note']);
        Validator::make($body, [
            'employee' => ['nullable', 'string', 'required_without_all:equipment,virtual_machine', 'prohibits:equipment,virtual_machine'],
            'equipment' => ['nullable', 'string', 'prohibits:virtual_machine'],
            'virtual_machine' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
        ], ['employee.required_without_all' => 'Name the employee, the equipment or the virtual machine the seat goes to.'])->validate();

        $holder = match (true) {
            isset($body['employee']) => $this->resolve(Employee::query()->current(), $body['employee'], 'employee'),
            isset($body['virtual_machine']) => $this->resolve(VirtualMachine::query()->active(), $body['virtual_machine'], 'virtual_machine'),
            default => $this->resolve(Asset::query()->active(), $body['equipment'], 'equipment'),
        };
        $field = $license->seatsFor() === 'asset' ? 'equipment' : 'employee';
        if (($field === 'employee') !== isset($body['employee'])) {
            throw ValidationException::withMessages([$field => [$field === 'equipment' ? 'Seats of this license go to equipment or virtual machines.' : 'Seats of this license go to employees.']]);
        }

        $seat = $seats->give($this->token($request), $license, $holder, $body['note'] ?? null);

        return (new SeatResource(SeatResource::load($seat->fresh())))
            ->additional(['meta' => ['over_allocated' => $license->fresh()->isOverAllocated()]])->response()->setStatusCode(201);
    }

    /**
     * Take a seat back
     *
     * The seat goes; the person, the equipment and the license stay. Needs `licenses.manage` and the plan's Software
     * and licenses.
     *
     * @apiResource App\Http\Resources\LicenseResource
     */
    public function takeBack(Request $request, string $license, string $seat, Seats $seats): JsonResponse
    {
        $license = $this->find(License::class, $license);
        $this->workIn($license);
        $this->body($request, []);
        $seat = $this->find(LicenseSeat::query()->where('license_id', $license->getKey()), $seat);

        $seats->takeBack($this->token($request), $seat);

        return $this->one($request, $license->fresh(), LicenseResource::class);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        Validator::make($body, ['purchased_on' => ['nullable', 'date_format:Y-m-d'], 'expires_on' => ['nullable', 'date_format:Y-m-d'], 'vendor' => ['nullable', 'string']])->validate();

        return $this->translate($body, self::FIELDS, self::REFERENCES);
    }
}
