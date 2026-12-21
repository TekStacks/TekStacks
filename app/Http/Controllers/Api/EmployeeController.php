<?php

namespace App\Http\Controllers\Api;

use App\Features\Feature;
use App\Features\FeatureKey;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Resources\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\People\Employees;
use App\Support\PublicIds;
use App\Tenancy\Tenancy;
use App\Writes\Conflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * People: the list and a record, adding and editing someone, and marking them as left
 * or current again, through Employees with the token as the actor. People are never deleted. In a directory synced
 * company, an edit the sync owns is overwritten at the next sync, as in the app.
 *
 * @group People and access
 *
 * @subgroup Employees
 *
 * @subgroupDescription The people equipment, seats and checklists belong to. People are never deleted: someone who leaves is marked as left. In a company synced from a directory, a field the sync owns is overwritten at the next sync.
 */
class EmployeeController extends ApiController
{
    private const FIELDS = ['name', 'email', 'location', 'department', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor'];

    /** Each include, the permission it needs, and the plan feature when it has one. */
    private const INCLUDES = ['equipment' => ['assets.view', null], 'seats' => ['licenses.view', Feature::Licenses], 'checklists' => ['checklists.view', Feature::Checklists]];

    /**
     * List employees
     *
     * Needs `employees.view`.
     *
     * @queryParam status string current by default, left, or all. Example: current
     * @queryParam location string Example: :location
     * @queryParam department string No-example
     * @queryParam search string Matches the name or email. No-example
     * @queryParam include string Any of equipment, seats, checklists, each with its own permission. No-example
     * @queryParam limit integer Up to 100 records, 25 by default. Example: 25
     * @queryParam starting_after string The last id of the page before, to get the next page. No-example
     * @queryParam ending_before string The first id of the page after, to go back a page. No-example
     * @queryParam updated_since string Only records changed at or after this time, ISO 8601, for syncing. No-example
     *
     * @apiResourceCollection App\Http\Resources\EmployeeResource
     */
    public function index(Request $request): JsonResponse
    {
        $this->validateQuery($request, [
            'status' => ['sometimes', 'in:current,left,all'], 'location' => ['sometimes', 'string'], 'department' => ['sometimes', 'string'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);
        if (($refused = $this->refuseIncludes($request)) !== null) {
            return $refused;
        }

        $query = Employee::query();
        match ($request->query('status', 'current')) {
            'left' => $query->where('account_enabled', false),
            'all' => null,
            default => $query->current(),
        };
        if ($request->filled('location')) {
            $query->where('location_id', PublicIds::key(Location::class, $request->query('location')) ?? 0);
        }
        if ($request->filled('department')) {
            $query->where('department_id', PublicIds::key(Department::class, $request->query('department')) ?? 0);
        }
        if ($request->filled('search')) {
            $like = ReferenceController::like($request->query('search'));
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }

        return $this->list($request, $query, EmployeeResource::class, array_keys(self::INCLUDES));
    }

    /**
     * Get an employee
     *
     * Needs `employees.view`.
     *
     * @queryParam include string Any of equipment, seats, checklists, each with its own permission. No-example
     *
     * @apiResource App\Http\Resources\EmployeeResource
     */
    public function show(Request $request, string $employee): JsonResponse
    {
        if (($refused = $this->refuseIncludes($request)) !== null) {
            return $refused;
        }

        return $this->one($request, $this->find(Employee::class, $employee), EmployeeResource::class, array_keys(self::INCLUDES));
    }

    /**
     * Add an employee
     *
     * Needs `employees.manage`.
     *
     * @bodyParam name string required Example: Jane Doe
     * @bodyParam email string Unique in the client. Example: jane.doe@example.com
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam department string No-example
     * @bodyParam job_title string Example: Office manager
     * @bodyParam phone string No-example
     * @bodyParam mobile string No-example
     * @bodyParam extension string No-example
     * @bodyParam is_contractor boolean Example: false
     * @bodyParam start_onboarding boolean Starts onboarding; needs checklists.manage and Checklists. Example: false
     * @bodyParam client string The client, for a token for all clients. Example: :client
     *
     * @apiResource 201 App\Http\Resources\EmployeeResource
     */
    public function store(Request $request, Employees $employees): JsonResponse
    {
        $body = $this->body($request, [...self::FIELDS, 'start_onboarding']);
        $this->requireClient();
        Validator::make($body, ['start_onboarding' => ['sometimes', 'boolean']])->validate();
        $onboard = (bool) ($body['start_onboarding'] ?? false);
        if ($onboard && ($refused = $this->refuse($request, 'checklists.manage', Feature::Checklists)) !== null) {
            return $refused;
        }

        [$employee] = $this->named(self::names(), fn () => $employees->add($this->token($request), $this->data($body), $onboard));

        return $this->one($request, $employee->fresh(), EmployeeResource::class, status: 201);
    }

    /**
     * Edit an employee
     *
     * Only the fields sent change. Needs `employees.manage`.
     *
     * @bodyParam name string No-example
     * @bodyParam email string Unique in the client. Example: jane.doe@example.com
     * @bodyParam location string A location's id. Example: :location
     * @bodyParam department string No-example
     * @bodyParam job_title string Example: Office manager
     * @bodyParam phone string No-example
     * @bodyParam mobile string No-example
     * @bodyParam extension string No-example
     * @bodyParam is_contractor boolean Example: false
     *
     * @apiResource App\Http\Resources\EmployeeResource
     */
    public function update(Request $request, string $employee, Employees $employees): JsonResponse
    {
        $employee = $this->find(Employee::class, $employee);
        $this->workIn($employee);
        $body = $this->body($request, self::FIELDS);

        $this->named(self::names(), fn () => $employees->save($this->token($request), $employee, $this->data($body)));

        return $this->one($request, $employee->fresh(), EmployeeResource::class);
    }

    /**
     * Mark as left
     *
     * Offboarding starts when the company has it on. Someone who already left is a 409. Needs `employees.manage`.
     *
     * @apiResource App\Http\Resources\EmployeeResource
     */
    public function leave(Request $request, string $employee, Employees $employees): JsonResponse
    {
        return $this->setCurrent($request, $employee, $employees, false);
    }

    /**
     * Mark as current again
     *
     * Someone already current is a 409. Needs `employees.manage`.
     *
     * @apiResource App\Http\Resources\EmployeeResource
     */
    public function return(Request $request, string $employee, Employees $employees): JsonResponse
    {
        return $this->setCurrent($request, $employee, $employees, true);
    }

    private function setCurrent(Request $request, string $publicId, Employees $employees, bool $current): JsonResponse
    {
        $employee = $this->find(Employee::class, $publicId);
        $this->workIn($employee);
        $this->body($request, []);
        if ((bool) $employee->account_enabled === $current) {
            throw new Conflict($current ? 'This employee is already current.' : 'This employee has already left.');
        }

        $employees->save($this->token($request), $employee, ['account_enabled' => $current]);

        return $this->one($request, $employee->fresh(), EmployeeResource::class);
    }

    /** What ?include= asks for that the token or the plan does not have. */
    private function refuseIncludes(Request $request): ?JsonResponse
    {
        foreach ($this->includes($request, array_keys(self::INCLUDES)) as $include) {
            [$permission, $feature] = self::INCLUDES[$include];
            if (($refused = $this->refuse($request, $permission, $feature)) !== null) {
                return $refused;
            }
        }

        return null;
    }

    private function refuse(Request $request, string $permission, ?FeatureKey $feature): ?JsonResponse
    {
        if (! $this->token($request)->can($permission)) {
            return AuthenticateApiToken::lacks($request, $permission);
        }
        if ($feature !== null && ! app(Tenancy::class)->tenant()->hasFeature($feature)) {
            return AuthenticateApiToken::error(403, $feature->label().' is not included in this company\'s plan.');
        }

        return null;
    }

    /** @return array<string, string> */
    private static function names(): array
    {
        return ['location_id' => 'location', 'department_id' => 'department'];
    }

    /**
     * The body as Employees takes it, location and department resolved inside the client.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function data(array $body): array
    {
        Validator::make($body, [
            'location' => ['nullable', 'string'], 'department' => ['nullable', 'string'],
            'name' => ['sometimes', 'nullable', 'string'], 'email' => ['nullable', 'string'], 'job_title' => ['nullable', 'string'],
            'phone' => ['nullable', 'string'], 'mobile' => ['nullable', 'string'], 'extension' => ['nullable', 'string'],
        ])->validate();

        $data = array_intersect_key($body, array_flip(['name', 'email', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor']));
        if (array_key_exists('location', $body)) {
            $data['location_id'] = $this->key(Location::class, $body['location'], 'location');
        }
        if (array_key_exists('department', $body)) {
            $data['department_id'] = $this->key(Department::class, $body['department'], 'department');
        }

        return $data;
    }
}
