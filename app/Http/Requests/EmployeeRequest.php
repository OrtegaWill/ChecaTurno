<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Support\EmployeeCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('employees.manage');
    }

    protected function prepareForValidation(): void
    {
        $code = trim((string) $this->input('employee_code'));
        $this->merge([
            'employee_code' => EmployeeCode::isValid($code) ? EmployeeCode::normalize($code) : $code,
            'create_account' => $this->boolean('create_account'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');

        return [
            'employee_code' => ['required', 'regex:/^[1-9]\d{0,5}$/', Rule::unique('employees', 'employee_code')->ignore($employee?->id)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'second_last_name' => ['nullable', 'string', 'max:100'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('is_active', true)],
            'position_id' => ['nullable', Rule::exists('positions', 'id')->where('is_active', true)],
            'supervisor_id' => ['nullable', 'integer', 'exists:employees,id'],
            'hire_date' => ['required', 'date'],
            'status' => ['required', Rule::enum(EmployeeStatus::class)],
            'termination_date' => ['nullable', 'required_if:status,TERMINATED', 'date', 'after_or_equal:hire_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'create_account' => ['boolean'],
            'account_email' => ['exclude_unless:create_account,true', 'required', 'email', 'max:150', Rule::unique('users', 'email')],
            'account_role' => ['exclude_unless:create_account,true', 'required', Rule::in(['EMPLOYEE', 'SUPERVISOR'])],
            'account_password' => ['exclude_unless:create_account,true', 'required', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, mixed> campos de la ficha */
    public function employeeData(): array
    {
        return $this->safe()->only([
            'employee_code', 'first_name', 'last_name', 'second_last_name', 'contact_email', 'phone',
            'department_id', 'position_id', 'supervisor_id', 'hire_date', 'status', 'termination_date', 'notes',
        ]);
    }

    /** @return array{email: string, role: string, password: string}|null */
    public function accountData(): ?array
    {
        if (! $this->boolean('create_account')) {
            return null;
        }

        return [
            'email' => (string) $this->validated('account_email'),
            'role' => (string) $this->validated('account_role'),
            'password' => (string) $this->validated('account_password'),
        ];
    }
}
