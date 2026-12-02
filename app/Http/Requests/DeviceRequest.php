<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('devices.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => 'Escribe un alias para el equipo (por ejemplo, Recepción).'];
    }
}
