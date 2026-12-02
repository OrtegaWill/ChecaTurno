<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PermissionType;
use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permiso por horas o días que no se descuenta de vacaciones (SPEC-07 §2). Fechas guardadas en UTC. */
class PermissionRequest extends Model
{
    protected $guarded = [];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'permission_type' => PermissionType::class,
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'status' => RequestStatus::class,
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
