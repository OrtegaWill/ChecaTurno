<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeviceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Computadora autorizada para checar (SPEC-04). Nunca se elimina: se conserva el historial. */
class AuthorizedDevice extends Model
{
    protected $guarded = [];

    /** RNF-DEV-04: ninguna credencial ni identificador sale en JSON o arreglos. */
    protected $hidden = ['device_uuid', 'token_hash'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Las computadoras autorizadas no se eliminan.'));
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'status' => DeviceStatus::class,
            'activated_at' => 'datetime',
            'last_used_at' => 'datetime',
            'disabled_at' => 'datetime',
            'ip_anomaly_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return HasMany<DeviceActivationCode, $this> */
    public function activationCodes(): HasMany
    {
        return $this->hasMany(DeviceActivationCode::class, 'device_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
