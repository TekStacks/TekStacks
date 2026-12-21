<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates a person in the current tenant's current organization, so call it
 * inside Tenancy::run().
 *
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'department_id' => fn () => Department::named(fake()->randomElement(['Finance', 'Sales', 'Engineering', 'Operations']))->getKey(),
            'job_title' => fake()->jobTitle(),
        ];
    }
}
