<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Support\PunchHistory;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'employee_code', 'first_name', 'last_name', 'second_last_name', 'contact_email', 'phone',
    'department_id', 'position_id', 'supervisor_id', 'hire_date', 'termination_date', 'status', 'notes',
])]
#[Hidden(['nip_hash'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => EmployeeStatus::class,
            'hire_date' => 'date:Y-m-d',
            'termination_date' => 'date:Y-m-d',
            'nip_changed_at' => 'datetime',
            'nip_locked_until' => 'datetime',
            'nip_must_change' => 'boolean',
        ];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_id');
    }

    /** @return HasMany<Employee, $this> */
    public function team(): HasMany
    {
        return $this->hasMany(self::class, 'supervisor_id');
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** @return HasMany<EmployeeScheduleAssignment, $this> */
    public function scheduleAssignments(): HasMany
    {
        return $this->hasMany(EmployeeScheduleAssignment::class)->orderByDesc('effective_from');
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name} {$this->second_last_name}");
    }

    /**
     * RN-EMP-02 / CA-EMP-02: con checadas el número es inmutable y no se borra el empleado.
     * La tabla de checadas llega en la Fase 5; hasta entonces ningún empleado tiene historial.
     */
    public function hasPunches(): bool
    {
        return app(PunchHistory::class)->exists($this);
    }

    /** Asignación vigente en una fecha local 'Y-m-d' (RF-HOR-04). */
    public function scheduleOn(string $localDate): ?EmployeeScheduleAssignment
    {
        return $this->scheduleAssignments()
            ->whereDate('effective_from', '<=', $localDate)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $localDate))
            ->with('schedule.days')
            ->first();
    }

    /**
     * Alcance por rol (SPEC-01, CA-ROL-02): admin ve todo; supervisor solo su equipo; el resto nada.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->permissionScope('employees.view')) {
            'all' => $query,
            'team' => $user->employee_id === null
                ? $query->whereRaw('1 = 0')
                : $query->where('supervisor_id', $user->employee_id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Empleados sobre los que el usuario puede actuar con un permiso con alcance (SPEC-01): todos, los de su equipo
     * o él mismo. Con `$includeSelf = false`, un supervisor no se incluye a sí mismo (RN-ROL-02).
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeInScopeOf(Builder $query, User $user, string $permission, bool $includeSelf = true): Builder
    {
        $own = $user->employee_id ?? 0;

        return match ($user->permissionScope($permission)) {
            'all' => $query,
            'team' => $query->where(fn (Builder $w) => $includeSelf
                ? $w->where('supervisor_id', $own)->orWhere('id', $own)
                : $w->where('supervisor_id', $own)->where('id', '!=', $own)),
            'own' => $includeSelf ? $query->where('id', $own) : $query->whereRaw('1 = 0'),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
