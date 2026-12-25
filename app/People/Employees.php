<?php

namespace App\People;

use App\Auth\Actor;
use App\Checklists\StartOnChange;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;
use App\Writes\Authorize;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Adding and editing employees, including marking them as left. Each needs employees.manage. People are never deleted.
 * Marking someone as left starts offboarding when the company has that automated (Employee::booted); onboarding a
 * person added by hand is asked for here.
 */
final class Employees
{
    private const FIELDS = ['name', 'email', 'location_id', 'department_id', 'job_title', 'phone', 'mobile', 'extension', 'is_contractor', 'account_enabled'];

    /**
     * @param  array<string, mixed>  $data  the employee's fields; location_id and department_id integer keys in the client
     * @return array{0: Employee, 1: ?Checklist} the employee, and the onboarding checklist when one started
     */
    public function add(?Actor $actor, array $data, bool $startOnboarding = false): array
    {
        Authorize::to($actor, 'employees.manage');
        if ($startOnboarding) {
            Authorize::to($actor, 'checklists.manage');
        }

        $data = Arr::only($data, self::FIELDS);
        $this->validate(null, $data);

        $employee = Employee::create($data);
        $checklist = $startOnboarding ? app(StartOnChange::class)($employee, 'onboard', chosen: true) : null;

        return [$employee, $checklist];
    }

    /**
     * Changes someone's details. account_enabled false marks them as left.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?Actor $actor, Employee $employee, array $data): Employee
    {
        Authorize::to($actor, 'employees.manage');

        $data = Arr::only($data, self::FIELDS);
        $this->validate($employee, $data);

        $employee->update($data);

        return $employee;
    }

    /** Removes someone, for an import undone before anything used them. */
    public function delete(?Actor $actor, Employee $employee): void
    {
        Authorize::to($actor, 'employees.manage');

        $employee->delete();
    }

    /** @param  array<string, mixed>  $data */
    private function validate(?Employee $employee, array $data): void
    {
        $organizationId = $employee?->organization_id ?? app(Tenancy::class)->organization()->getKey();
        $sometimes = $employee === null ? [] : ['sometimes'];
        $inClient = fn (string $model) => fn (string $attribute, mixed $value, \Closure $fail) => $value === null
            || $model::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)->whereKey($value)->exists()
            || $fail('Pick one of this client\'s.');

        Validator::make($data, [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($employee, $organizationId) {
                if (filled($value) && Employee::withoutGlobalScope(OrganizationScope::class)->where('organization_id', $organizationId)
                    ->where('email', Str::lower(trim($value)))->whereKeyNot($employee?->getKey() ?? 0)->exists()) {
                    $fail('Someone here already has that email.');
                }
            }],
            'location_id' => ['nullable', 'integer', $inClient(Location::class)],
            'department_id' => ['nullable', 'integer', $inClient(Department::class)],
            'job_title' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'mobile' => ['nullable', 'string', 'max:40'],
            'extension' => ['nullable', 'string', 'max:20'],
            'is_contractor' => ['sometimes', 'boolean'],
            'account_enabled' => ['sometimes', 'boolean'],
        ], [], ['location_id' => 'location', 'department_id' => 'department', 'job_title' => 'job title'])->validate();
    }
}
