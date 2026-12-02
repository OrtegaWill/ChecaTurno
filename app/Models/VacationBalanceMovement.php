<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Movimiento del saldo de vacaciones: inmutable, como el libro de un saldo (RF-VAC-02). */
class VacationBalanceMovement extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'ADMIN_CREDIT' => 'Abono del administrador',
        'ADMIN_DEBIT' => 'Cargo del administrador',
        'VACATION_USE' => 'Vacaciones aprobadas',
        'REVERSAL' => 'Cancelación de vacaciones',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los movimientos de saldo no se pueden modificar.'));
        static::deleting(fn () => throw new LogicException('Los movimientos de saldo no se pueden eliminar.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['days_delta' => 'decimal:2', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<VacationBalance, $this> */
    public function balance(): BelongsTo
    {
        return $this->belongsTo(VacationBalance::class, 'vacation_balance_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function label(): string
    {
        return self::LABELS[$this->movement_type] ?? $this->movement_type;
    }
}
