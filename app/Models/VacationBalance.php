<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Saldo anual de vacaciones de un empleado (RF-VAC-01). Solo cambia mediante un movimiento (RF-VAC-02). */
class VacationBalance extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['days_available' => 'decimal:2'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<VacationBalanceMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(VacationBalanceMovement::class)->orderByDesc('id');
    }
}
