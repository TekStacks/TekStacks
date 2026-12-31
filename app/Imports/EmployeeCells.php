<?php

namespace App\Imports;

use App\Assets\FieldKind;
use App\Auth\Actor;
use App\Models\AssetField;
use App\Models\Employee;
use App\Tenancy\OrganizationScope;
use App\Tenancy\Tenancy;

/**
 * The cells of a record type's Employee custom fields. A row names an employee of the client in view by email; the
 * record, and a change proposed to it, holds the employee's public id. Someone who cannot see employees may fill in none
 * of these fields, and is never told whose email a cell holds.
 */
final class EmployeeCells
{
    /** @var array<string, ?Employee> who each email names, by client and email */
    private array $byEmail = [];

    /** @var array<string, ?Employee> who each stored value names, by public id */
    private array $byPublicId = [];

    /**
     * @param  array<string, string>  $fields  the type's current Employee fields, keyed `custom.{key}`, with their labels
     * @param  bool  $sees  whether the actor can see employees
     */
    private function __construct(private readonly array $fields, private readonly bool $sees) {}

    /** The Employee cells of the record type, for the actor filling them in or reading them; null is the system. */
    public static function of(string $recordType, ?Actor $actor): self
    {
        return new self(RecordTypes::customFields(RecordTypes::get($recordType)['custom'])->where('kind', FieldKind::Employee)
            ->mapWithKeys(fn (AssetField $field) => ["custom.{$field->key}" => $field->label])->all(), $actor === null || $actor->can('employees.view'));
    }

    /**
     * Why each cell the actor may not fill in is refused.
     *
     * @param  array<string, string>  $values
     * @return array<string, string> by field
     */
    public function refused(array $values): array
    {
        return $this->sees ? [] : array_map(fn (string $label) => "Only someone who can see employees can fill in {$label}.", array_intersect_key($this->fields, $values));
    }

    /**
     * A row's values with each Employee cell as the public id of the employee it names, one that names nobody left out.
     *
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public function read(array $values): array
    {
        foreach (array_intersect_key($values, $this->fields) as $field => $email) {
            $employee = $this->withEmail($email);
            if ($employee === null) {
                unset($values[$field]);
            } else {
                $values[$field] = $employee->public_id;
            }
        }

        return $values;
    }

    /**
     * Why each cell of a row that names nobody is not filled in.
     *
     * @param  array<string, string>  $values
     * @return array<string, string> by field
     */
    public function unmatched(array $values): array
    {
        $unmatched = [];
        foreach ($this->sees ? array_intersect_key($values, $this->fields) : [] as $field => $email) {
            if ($this->withEmail($email) === null) {
                $unmatched[$field] = "No employee has the email \"{$email}\", so {$this->fields[$field]} is not filled in.";
            }
        }

        return $unmatched;
    }

    /** The name of the employee a cell or a stored value names, or null when it names nobody or is no Employee field's. */
    public function name(string $field, ?string $value): ?string
    {
        return $value === null || ! isset($this->fields[$field]) ? null : $this->employee($value)?->name;
    }

    /** Whether a cell leaves the employee a stored value names in place: it names the same one, or nobody. */
    public function keeps(string $field, string $stored, string $cell): bool
    {
        if (! $this->sees || ! isset($this->fields[$field])) {
            return false;
        }
        $named = $this->withEmail($cell);

        return $named === null || $named->public_id === $stored;
    }

    /**
     * The client's current employees to pick from for a cell, by email with their names; those with no email are left
     * out, and so is everyone for someone who cannot see employees.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        return ! $this->sees ? [] : Employee::query()->current()->whereNotNull('email')->orderBy('name')->get()
            ->mapWithKeys(fn (Employee $employee) => [$employee->email => $employee->name.($employee->job_title ? ', '.$employee->job_title : '')])->all();
    }

    /** A record's value as a cell gives it: an employee by email, null for one with none, and any other field's as is. */
    public function cell(string $field, string $value): ?string
    {
        return isset($this->fields[$field]) ? ($this->sees ? $this->employee($value)?->email : null) : $value;
    }

    /** The employee a stored value names by public id, or a cell by email. */
    private function employee(string $value): ?Employee
    {
        return str_starts_with($value, Employee::PUBLIC_ID_PREFIX.'_') ? $this->withPublicId($value) : ($this->sees ? $this->withEmail($value) : null);
    }

    private function withPublicId(string $publicId): ?Employee
    {
        if (! array_key_exists($publicId, $this->byPublicId)) {
            $this->byPublicId[$publicId] = Employee::withoutGlobalScope(OrganizationScope::class)->where('public_id', $publicId)->first();
        }

        return $this->byPublicId[$publicId];
    }

    private function withEmail(string $email): ?Employee
    {
        $email = mb_strtolower(trim($email));
        $key = app(Tenancy::class)->organization()->getKey().' '.$email;
        if (! array_key_exists($key, $this->byEmail)) {
            $this->byEmail[$key] = Employee::query()->where('email', $email)->first();
        }

        return $this->byEmail[$key];
    }
}
