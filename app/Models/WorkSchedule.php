<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'late_tolerance_minutes', 'is_active'])]
class WorkSchedule extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'late_tolerance_minutes' => 'integer'];
    }

    /** @return HasMany<WorkScheduleDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(WorkScheduleDay::class, 'schedule_id')->orderBy('iso_weekday');
    }

    /** @return HasMany<EmployeeScheduleAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeScheduleAssignment::class, 'schedule_id');
    }

    /** RF-HOR-05 (alternativa v1): con asignaciones ya iniciadas el horario no se edita, se duplica. */
    public function hasHistory(string $today): bool
    {
        return $this->assignments()->whereDate('effective_from', '<=', $today)->exists();
    }

    /** Horas semanales programadas (RN-HOR-01, solo informativo). */
    public function weeklyHours(): float
    {
        return round($this->days->sum(fn (WorkScheduleDay $d) => $d->durationMinutes()) / 60, 2);
    }
}
