<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Attendance\EvaluateClosedDays;
use App\Actions\Devices\ReviewDevices;
use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\RequestStatus;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AuthorizedDevice;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\VacationRequest;
use Carbon\CarbonImmutable;

/**
 * Estructura del dashboard (SPEC-08 §1). Los valores se enchufan por fases; las solicitudes
 * pendientes respetan el alcance del usuario.
 */
final class DashboardCards
{
    /** @return list<array{key: string, title: string, value: int, hint: string, variant: string}> */
    public static function cards(?User $user = null): array
    {
        return [
            ['key' => 'present', 'title' => 'Presentes', 'value' => AttendanceRecord::query()->where('local_work_date', CompanyTime::now()->toDateString())->where('event_type', 'ENTRY')->distinct()->count('employee_id'), 'hint' => 'Con jornada abierta o cerrada hoy', 'variant' => 'success'],
            ['key' => 'absent', 'title' => 'Ausentes aún', 'value' => 0, 'hint' => 'Esperados y sin entrada', 'variant' => 'warning'],
            ['key' => 'late', 'title' => 'Retardos de hoy', 'value' => 0, 'hint' => 'Entradas después de la tolerancia', 'variant' => 'warning'],
            ['key' => 'pending_requests', 'title' => 'Solicitudes pendientes', 'value' => self::pendingRequests($user), 'hint' => 'Vacaciones y permisos', 'variant' => 'primary'],
            ['key' => 'open_incidents', 'title' => 'Incidencias abiertas', 'value' => AttendanceIncident::where('status', 'OPEN')->count(), 'hint' => 'Por revisar', 'variant' => 'danger'],
            ['key' => 'active_devices', 'title' => 'Equipos activos', 'value' => AuthorizedDevice::where('status', DeviceStatus::Active->value)->count(), 'hint' => 'Computadoras autorizadas', 'variant' => 'secondary'],
        ];
    }

    /** Solicitudes de vacaciones y permisos por resolver, dentro del alcance de quien mira (RF-VAC-04, RF-PER-03). */
    private static function pendingRequests(?User $user): int
    {
        $employees = $user === null ? Employee::query()->select('id') : Employee::query()->inScopeOf($user, 'requests.review', false)->select('id');

        return VacationRequest::query()->whereIn('employee_id', $employees)->where('status', RequestStatus::Pending->value)->count()
            + PermissionRequest::query()->whereIn('employee_id', $employees)->where('status', RequestStatus::Pending->value)->count();
    }

    /**
     * Alertas del panel, limitadas al alcance del usuario. RF-HOR-04: empleados activos sin horario vigente.
     *
     * @return list<string>
     */
    public static function alerts(?User $user = null): array
    {
        if ($user === null) {
            return [];
        }

        $today = CompanyTime::now()->toDateString();
        $withoutSchedule = Employee::query()->visibleTo($user)
            ->where('status', EmployeeStatus::Active->value)
            ->whereDoesntHave('scheduleAssignments', fn ($q) => $q
                ->whereDate('effective_from', '<=', $today)
                ->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today)))
            ->count();

        $alerts = $withoutSchedule > 0 ? ["Sin horario asignado: {$withoutSchedule} empleado(s) activo(s). No generan retardos ni faltas."] : [];

        // RF-DEV-10: 5 o más intentos rechazados de equipos no autorizados en la última hora.
        if ($user->can('devices.manage')) {
            $rejected = SecurityEvent::whereIn('event_type', ['UNAUTHORIZED_DEVICE', 'REVOKED_DEVICE_USED'])->where('created_at', '>=', now()->subHour())->count();
            if ($rejected >= 5) {
                $alerts[] = "Seguridad: {$rejected} intentos rechazados de equipos no autorizados en la última hora.";
            }

            // SPEC-04 §5: cambio anómalo de IP y recordatorio mensual de revisión.
            $anomalies = AuthorizedDevice::whereNotNull('ip_anomaly_at')->where('status', DeviceStatus::Active->value)->count();
            if ($anomalies > 0) {
                $alerts[] = "Equipos: {$anomalies} equipo(s) se usaron desde una red distinta a la habitual. Revísalos en Computadoras.";
            }
            if (ReviewDevices::isDue()) {
                $alerts[] = 'Equipos: toca la revisión mensual de computadoras autorizadas.';
            }
        }

        // RN-TIE-01: desviación del reloj del servidor en las últimas 24 horas.
        if ($user->can('dashboard.admin') && SecurityEvent::where('event_type', 'CLOCK_DRIFT')->where('created_at', '>=', now()->subDay())->exists()) {
            $alerts[] = 'La hora del servidor se desvió más de 60 s de la referencia. Revisa el reloj del servidor (RN-TIE-01).';
        }

        // H10: un respaldo propio falló en las últimas 24 horas, o no hay ninguno reciente tras haberse usado.
        if ($user->can('dashboard.admin') && SecurityEvent::where('event_type', 'BACKUP_FAILED')->where('created_at', '>=', now()->subDay())->exists()) {
            $alerts[] = 'El respaldo de la base de datos falló en las últimas 24 horas. Revisa Eventos de seguridad y db:backup.';
        }

        // RF-ASI-05: la evaluación diaria no corre (cron caído).
        $lastRun = Settings::get(EvaluateClosedDays::SETTING);
        if ($user->can('dashboard.admin') && is_string($lastRun) && CarbonImmutable::parse($lastRun)->lt(now()->subHours(36))) {
            $alerts[] = 'La evaluación diaria de asistencia no se ha ejecutado en más de 36 horas. Revisa el cron (schedule:run).';
        }

        return $alerts;
    }
}
