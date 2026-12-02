<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PunchEvent;
use App\Support\Settings;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * RF-CHK-04: número, NIP, evento solicitado y request_id. No existe ningún campo de hora: si el navegador
 * envía uno, `validated()` lo descarta (CA-CHK-13).
 */
final class PunchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la autorización es del equipo (middleware) y del NIP (RecordPunch)
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $events = (bool) Settings::get('meal_break_enabled', false)
            ? array_column(PunchEvent::cases(), 'value')
            : [PunchEvent::Entry->value, PunchEvent::Exit->value];

        return [
            'employee_code' => ['required', 'string', 'max:30'],
            'nip' => ['required', 'string', 'max:20'],
            'event' => ['required', Rule::in($events)],
            'request_id' => ['required', 'uuid'],
            'new_nip' => ['nullable', 'string', 'max:20'],
            'new_nip_confirmation' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'employee_code.required' => 'Escribe tu número de empleado y tu NIP.',
            'nip.required' => 'Escribe tu número de empleado y tu NIP.',
            'event.in' => 'Esa opción no está disponible.',
            'event.required' => 'Elige si vas a registrar entrada o salida.',
            'request_id.*' => 'Recarga la pantalla e inténtalo de nuevo.',
        ];
    }

    /** Respuesta JSON con un solo mensaje y sin devolver lo escrito (el NIP nunca regresa al navegador). */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error', 'reason' => 'validation', 'message' => (string) $validator->errors()->first(),
        ], 422)->header('Cache-Control', 'no-store'));
    }
}
