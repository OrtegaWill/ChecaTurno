<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Incidencia de asistencia (SPEC-06 §5). Se revisa en la bandeja de incidencias (RF-INC-01 a 04). */
class AttendanceIncident extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'incident_date' => 'date:Y-m-d',
            'reviewed_at' => 'datetime',
            'status' => IncidentStatus::class,
            'justification_type' => JustificationType::class,
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<IncidentType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(IncidentType::class, 'incident_type_id');
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<VacationRequest, $this> */
    public function vacationRequest(): BelongsTo
    {
        return $this->belongsTo(VacationRequest::class);
    }

    /** @return BelongsTo<PermissionRequest, $this> */
    public function permissionRequest(): BelongsTo
    {
        return $this->belongsTo(PermissionRequest::class);
    }

    /**
     * Incidencias que el usuario puede ver (incidents.view): todas, las de su equipo o solo las propias.
     *
     * @param  Builder<AttendanceIncident>  $query
     * @return Builder<AttendanceIncident>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->permissionScope('incidents.view')) {
            'all' => $query,
            'team' => $query->where(fn (Builder $w) => $w
                ->whereIn('employee_id', Employee::query()->where('supervisor_id', $user->employee_id ?? 0)->select('id'))
                ->orWhere('employee_id', $user->employee_id ?? 0)),
            'own' => $query->where('employee_id', $user->employee_id ?? 0),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
