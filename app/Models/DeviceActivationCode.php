<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Código de activación de un solo uso; solo se guarda su SHA-256 (SPEC-04 §2). */
class DeviceActivationCode extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** @return BelongsTo<AuthorizedDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AuthorizedDevice::class, 'device_id');
    }
}
