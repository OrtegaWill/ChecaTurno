<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\WorkSchedule;
use App\Models\WorkScheduleDay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('schedules.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var WorkSchedule|null $schedule */
        $schedule = $this->route('schedule');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('work_schedules', 'name')->ignore($schedule?->id)],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,60'],
            'is_active' => ['boolean'],
            'days' => ['array'],
            'days.*.work' => ['nullable', 'boolean'],
            'days.*.start' => ['nullable', 'date_format:H:i'],
            'days.*.end' => ['nullable', 'date_format:H:i'],
        ];
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $days = $this->workingDays();

            if ($days === []) {
                $validator->errors()->add('days', 'Marca al menos un día de trabajo.');
            }
            foreach ($this->input('days', []) as $weekday => $day) {
                if (! is_numeric($weekday) || $weekday < 1 || $weekday > 7) {
                    $validator->errors()->add('days', 'Día de la semana inválido.');
                } elseif (! empty($day['work'])) {
                    if (empty($day['start']) || empty($day['end'])) {
                        $validator->errors()->add("days.{$weekday}.start", WorkScheduleDay::WEEKDAYS[(int) $weekday].': captura entrada y salida.');
                    } elseif ($day['start'] === $day['end']) {
                        $validator->errors()->add("days.{$weekday}.end", WorkScheduleDay::WEEKDAYS[(int) $weekday].': la entrada y la salida no pueden ser iguales.');
                    }
                }
            }
        }];
    }

    /** @return array<int, array{start: string, end: string}> días marcados como laborables, indexados por iso_weekday */
    public function workingDays(): array
    {
        $days = [];
        foreach ($this->input('days', []) as $weekday => $day) {
            if (! empty($day['work']) && ! empty($day['start']) && ! empty($day['end'])) {
                $days[(int) $weekday] = ['start' => $day['start'], 'end' => $day['end']];
            }
        }
        ksort($days);

        return $days;
    }

    /** @return array{name: string, late_tolerance_minutes: int, is_active: bool, days: array<int, array{start: string, end: string}>} */
    public function scheduleData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'late_tolerance_minutes' => (int) $this->validated('late_tolerance_minutes'),
            'is_active' => $this->boolean('is_active', true),
            'days' => $this->workingDays(),
        ];
    }
}
