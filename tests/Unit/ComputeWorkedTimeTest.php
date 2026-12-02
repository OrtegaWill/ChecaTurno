<?php

declare(strict_types=1);

use App\Enums\PunchEvent;
use App\Models\AttendanceRecord;
use App\Support\Attendance\ComputeWorkedTime;
use Carbon\CarbonImmutable;

function rec(int $id, PunchEvent $event, string $utc): AttendanceRecord
{
    return (new AttendanceRecord)->forceFill(['id' => $id, 'event_type' => $event, 'recorded_at' => CarbonImmutable::parse($utc)]);
}

it('CA-ASI-05 suma 8 horas de un turno nocturno', function () {
    $result = (new ComputeWorkedTime)->handle([
        rec(1, PunchEvent::Entry, '2026-12-07 04:00:00'), rec(2, PunchEvent::Exit, '2026-12-07 12:00:00'),
    ]);

    expect($result['minutes'])->toBe(480)->and($result['complete_shifts'])->toBe(1)->and($result['unclosed'])->toBe([]);
});

it('RN-ASI-07 suma varias jornadas del mismo día', function () {
    $result = (new ComputeWorkedTime)->handle([
        rec(1, PunchEvent::Entry, '2026-12-07 15:00:00'), rec(2, PunchEvent::Exit, '2026-12-07 17:00:00'),
        rec(3, PunchEvent::Entry, '2026-12-07 18:00:00'), rec(4, PunchEvent::Exit, '2026-12-07 20:30:00'),
    ]);

    expect($result['minutes'])->toBe(270)->and($result['complete_shifts'])->toBe(2);
});

it('CA-ASI-04 una entrada sin salida no cuenta como horas trabajadas', function () {
    $result = (new ComputeWorkedTime)->handle([rec(1, PunchEvent::Entry, '2026-12-07 15:00:00')]);

    expect($result['minutes'])->toBe(0)->and($result['unclosed'])->toHaveCount(1);
});

it('CA-ASI-09 la salida tardía suma el tiempo sin concepto de horas extra', function () {
    $result = (new ComputeWorkedTime)->handle([
        rec(1, PunchEvent::Entry, '2026-12-07 15:00:00'), rec(2, PunchEvent::Exit, '2026-12-08 01:30:00'),
    ]);

    expect($result['minutes'])->toBe(630)->and(array_keys($result))->toBe(['minutes', 'complete_shifts', 'unclosed']);
});

it('SPEC-06 §6 con comida se descuenta; la salida a comida sin regreso queda como omitida', function () {
    $paid = (new ComputeWorkedTime)->handle([
        rec(1, PunchEvent::Entry, '2026-12-07 15:00:00'), rec(2, PunchEvent::MealStart, '2026-12-07 19:00:00'),
        rec(3, PunchEvent::MealEnd, '2026-12-07 20:00:00'), rec(4, PunchEvent::Exit, '2026-12-08 00:00:00'),
    ]);
    $open = (new ComputeWorkedTime)->handle([
        rec(1, PunchEvent::Entry, '2026-12-07 15:00:00'), rec(2, PunchEvent::MealStart, '2026-12-07 19:00:00'), rec(3, PunchEvent::Exit, '2026-12-08 00:00:00'),
    ]);

    expect($paid['minutes'])->toBe(480)->and($open['minutes'])->toBe(0)->and($open['unclosed'])->toHaveCount(1);
});
