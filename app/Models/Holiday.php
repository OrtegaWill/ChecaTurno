<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['holiday_date', 'name', 'is_paid', 'created_by_user_id'])]
class Holiday extends Model
{
    protected function casts(): array
    {
        return ['holiday_date' => 'date:Y-m-d', 'is_paid' => 'boolean'];
    }

    /** RN-FES-01: consulta que usarán las reglas de asistencia (fecha laboral local 'Y-m-d'). */
    public static function isHoliday(string $localDate): bool
    {
        return self::query()->whereDate('holiday_date', $localDate)->exists();
    }
}
