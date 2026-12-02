<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    protected static int $sequence = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_code' => (string) (++self::$sequence),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'second_last_name' => fake()->lastName(),
            'hire_date' => '2026-01-05',
            'status' => EmployeeStatus::Active,
            'nip_hash' => Hash::make('581937'),
            'nip_must_change' => true,
        ];
    }

    public function status(EmployeeStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]
            + ($status === EmployeeStatus::Terminated ? ['termination_date' => '2026-06-30'] : []));
    }
}
