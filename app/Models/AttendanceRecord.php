<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PunchEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Checada. Nunca se edita ni se borra (RN-ASI-06, CA-ASI-11): las correcciones son movimientos nuevos (Fase 6).
 * Se crea solo con `RecordPunch`; por eso no hay atributos fillable.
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
}
