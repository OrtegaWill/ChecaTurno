<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PunchEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Checada. Nunca se edita ni se borra (RN-ASI-06, CA-ASI-11): las correcciones son movimientos nuevos (`AttendanceCorrection`).
 * Se crea solo con `RecordPunch` o con una corrección aprobada; por eso no hay atributos fillable.
 */
class AttendanceRecord extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** RNF-DEV-04: el agente y la IP no salen en JSON por accidente. */
    protected $hidden = ['ip_address', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Las checadas no se pueden modificar.'));
        static::deleting(fn () => throw new LogicException('Las checadas no se pueden eliminar.'));
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'event_type' => PunchEvent::class,
            'recorded_at' => 'datetime',
            'local_work_date' => 'date:Y-m-d',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<AuthorizedDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AuthorizedDevice::class, 'device_id');
    }

    /** @return HasMany<AttendanceCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class, 'attendance_record_id');
    }

    /**
     * Checadas que cuentan para el cálculo: las que no fueron anuladas ni sustituidas por una corrección
     * aprobada (SPEC-06 §7, RN-COR-04). Las pendientes no alteran nada.
     *
     * @param  Builder<AttendanceRecord>  $query
     * @return Builder<AttendanceRecord>
     */
    public function scopeEffective(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('attendance_corrections as c')
            ->whereColumn('c.attendance_record_id', 'attendance_records.id')
            ->where('c.status', AttendanceCorrection::APPROVED)
            ->whereIn('c.correction_type', ['VOID', 'REPLACEMENT']));
    }
}
