<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\EmployeeStatus;
use App\Enums\PunchEvent;
use App\Exceptions\PunchRejected;
use App\Models\AttendanceRecord;
use App\Models\AuthorizedDevice;
use App\Models\Employee;
use App\Support\Attendance\PunchSequence;
use App\Support\Attendance\WorkdayPlan;
use App\Support\Audit;
use App\Support\CompanyTime;
use App\Support\Nip;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Registra una checada del reloj (SPEC-05, RF-CHK-04 a RF-CHK-13). Orden de validación (RF-CHK-05):
 * equipo autorizado (middleware) → límite de intentos → empleado activo y NIP → secuencia e intervalo → registro.
 *
 * La hora la genera siempre el servidor: esta clase no recibe ninguna hora. El registro ocurre en una
 * transacción con bloqueo de la fila del empleado (RF-CHK-06) y es idempotente por `request_id` (RF-CHK-11).
 */
final class RecordPunch
{
    private const GENERIC_CREDENTIALS = 'Número de empleado o NIP incorrecto. Si ya intentaste varias veces, espera unos minutos o pide a un administrador que te lo desbloquee.';

    /** Hash de un NIP que no existe: iguala el tiempo de respuesta cuando el número no existe (RNF-CHK-02). */
    private const DUMMY_HASH = '$2y$10$u9D7AMdg3RXrp34nE7D33u2b4.BKtyZ6t6FyBWLzA1hUsJLnYltqq';

    public function __construct(private readonly PunchSequence $sequence) {}

    /** @throws PunchRejected */
    public function handle(
        AuthorizedDevice $device,
        Request $request,
        string $employeeCode,
        string $nip,
        PunchEvent $requested,
        string $requestId,
        ?string $newNip = null,
    ): PunchResult {
        $this->guardAttempts($device, $request);

        $employee = $this->authenticate($device, $request, $employeeCode, $nip);

        return DB::transaction(function () use ($employee, $device, $request, $nip, $requested, $requestId, $newNip): PunchResult {
            $employee = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            // RF-CHK-11: el mismo request_id devuelve el resultado original.
            $existing = AttendanceRecord::query()->where('employee_id', $employee->id)->where('client_request_id', $requestId)->first();
            if ($existing !== null) {
                return new PunchResult($existing, $this->firstName($employee), null, true);
            }

            if ($employee->nip_must_change) { // RF-CHK-13
                $this->changeNip($employee, $nip, $newNip);
            }

            $now = CarbonImmutable::now();
            $state = $this->sequence->for($employee, $now);

            if (! $state->allows($requested)) {
                throw new PunchRejected($this->sequenceMessage($state->last, $state->open && ! $state->stale, $requested, $state->allowed));
            }

            $minGap = max(0, (int) Settings::get('min_minutes_between_punches', 5));
            if ($state->last !== null && $state->last->recorded_at->gt($now->subMinutes($minGap))) { // RN-ASI-04
                throw new PunchRejected('Espera un momento antes de volver a checar.');
            }

            $workDate = $state->workDate ?? CompanyTime::workDate($now);
            $sequenceNo = 1 + (int) AttendanceRecord::query()->where('employee_id', $employee->id)->where('local_work_date', $workDate)->max('sequence_no');
            $isFirstEntry = $requested === PunchEvent::Entry
                && ! AttendanceRecord::query()->effective()->where('employee_id', $employee->id)->where('local_work_date', $workDate)->where('event_type', PunchEvent::Entry->value)->exists();

            $record = AttendanceRecord::create([
                'employee_id' => $employee->id,
                'device_id' => $device->id, // CA-DEV-10: la checada queda ligada al equipo
                'event_type' => $requested,
                'recorded_at' => $now,
                'local_work_date' => $workDate,
                'sequence_no' => $sequenceNo,
                'timezone' => CompanyTime::timezone(),
                'source' => 'KIOSK',
                'client_request_id' => $requestId,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
            ]);

            // RF-CHK-08: el retardo es informativo y solo aplica a la primera entrada del día (RN-ASI-07).
            $late = $isFirstEntry ? WorkdayPlan::for($employee, $workDate)->lateMinutes($now) : null;

            return new PunchResult($record, $this->firstName($employee), $late, false);
        });
    }

    /** RNF-CHK-01: 10 intentos fallidos por minuto por equipo y por IP. */
    private function guardAttempts(AuthorizedDevice $device, Request $request): void
    {
        foreach ($this->throttleKeys($device, $request) as $key) {
            if (RateLimiter::tooManyAttempts($key, 10)) {
                throw new PunchRejected('Demasiados intentos. Espera un minuto antes de volver a intentar.', 429, 'throttled');
            }
        }
    }

    /** @return list<string> */
    private function throttleKeys(AuthorizedDevice $device, Request $request): array
    {
        return ['punch-fail:device:'.$device->id, 'punch-fail:ip:'.$request->ip()];
    }

    private function authenticate(AuthorizedDevice $device, Request $request, string $code, string $nip): Employee
    {
        $employee = Employee::query()->where('employee_code', $code)->first();
        $locked = $employee?->nip_locked_until !== null && $employee->nip_locked_until->isFuture();
        $active = $employee?->status === EmployeeStatus::Active;

        // Siempre se compara contra un hash, exista o no el empleado (RNF-CHK-02).
        $valid = Hash::check($nip, $employee->nip_hash ?? self::DUMMY_HASH);

        if ($employee === null || ! $active || $locked || ! $valid) {
            $this->registerFailure($device, $request, $employee, $active && ! $locked);

            throw new PunchRejected(self::GENERIC_CREDENTIALS, 422, 'credentials');
        }

        if ($employee->failed_nip_attempts > 0) {
            $employee->forceFill(['failed_nip_attempts' => 0])->save();
        }

        return $employee;
    }

    /** Cuenta el fallo contra el equipo y la IP; si el empleado existe y está activo, también contra su NIP (SPEC-03 §2). */
    private function registerFailure(AuthorizedDevice $device, Request $request, ?Employee $employee, bool $countAgainstEmployee): void
    {
        foreach ($this->throttleKeys($device, $request) as $key) {
            RateLimiter::hit($key, 60);
        }

        Audit::security('PUNCH_AUTH_FAILED', null, null, $device->id);

        if ($employee === null || ! $countAgainstEmployee) {
            return;
        }

        $max = max(1, (int) Settings::get('nip_max_failed_attempts', 5));
        $minutes = max(1, (int) Settings::get('nip_lock_minutes', 5));

        DB::transaction(function () use ($employee, $device, $max, $minutes): void {
            $fresh = Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            if ($fresh === null) {
                return;
            }
            $attempts = $fresh->failed_nip_attempts + 1;
            if ($attempts >= $max) {
                $fresh->forceFill(['failed_nip_attempts' => 0, 'nip_locked_until' => now()->addMinutes($minutes)])->save();
                Audit::security('NIP_LOCKED', null, "Empleado #{$fresh->id} bloqueado {$minutes} min", $device->id);
            } else {
                $fresh->forceFill(['failed_nip_attempts' => $attempts])->save();
            }
        });
    }

    /** RF-CHK-13: primer uso o NIP restablecido; el NIP nuevo se valida con las reglas de SPEC-03. */
    private function changeNip(Employee $employee, string $currentNip, ?string $newNip): void
    {
        if ($newNip === null) {
            throw new PunchRejected('Crea tu NIP personal antes de checar.', 409, 'nip_change_required');
        }

        $length = Nip::length();
        if (preg_match('/^\d{'.$length.'}$/', $newNip) !== 1) {
            throw new PunchRejected("El NIP nuevo debe tener {$length} dígitos.", 422, 'nip_invalid');
        }
        if (Nip::isTrivial($newNip)) {
            throw new PunchRejected('El NIP nuevo es muy fácil de adivinar (por ejemplo 123456 o 111111). Elige otro.', 422, 'nip_invalid');
        }
        if ($newNip === $currentNip) {
            throw new PunchRejected('El NIP nuevo debe ser distinto al actual.', 422, 'nip_invalid');
        }

        $employee->forceFill(['nip_hash' => Hash::make($newNip), 'nip_must_change' => false, 'nip_changed_at' => now()])->save();
        Audit::record('employee.nip_changed', $employee, null, null, 'El empleado cambió su NIP en el reloj');
    }

    /** @param  list<PunchEvent>  $expected */
    private function sequenceMessage(?AttendanceRecord $last, bool $hasOpenShift, PunchEvent $requested, array $expected): string
    {
        if ($hasOpenShift && $last !== null && $requested === PunchEvent::Entry) {
            $at = CompanyTime::toLocal($last->recorded_at)->format('H:i');

            return "Ya registraste tu entrada a las {$at}. Si vas a salir, usa Registrar salida.";
        }
        if (! $hasOpenShift && $requested === PunchEvent::Exit) {
            return 'No tienes entrada registrada.';
        }

        return 'Ahora corresponde registrar: '.implode(' o ', array_map(fn (PunchEvent $e) => mb_strtolower($e->label()), $expected)).'.';
    }

    private function firstName(Employee $employee): string
    {
        return explode(' ', trim($employee->first_name))[0];
    }
}
