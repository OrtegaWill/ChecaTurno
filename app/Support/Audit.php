<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Punto único de escritura de auditoría y eventos de seguridad.
 * Llamar dentro de la misma transacción que el cambio (RF-AUD-03): si falla, falla el cambio.
 */
final class Audit
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        string $action,
        ?Model $entity = null,
        ?array $old = null,
        ?array $new = null,
        ?string $description = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'description' => $description,
            'old_values' => AuditRedactor::redact($old),
            'new_values' => AuditRedactor::redact($new),
            'ip_address' => request()->ip(),
            'user_agent' => self::agent(),
        ]);
    }

    public static function security(string $type, ?int $userId = null, ?string $details = null, ?int $deviceId = null): SecurityEvent
    {
        return SecurityEvent::create([
            'event_type' => $type,
            'user_id' => $userId ?? Auth::id(),
            'device_id' => $deviceId,
            'ip_address' => request()->ip(),
            'user_agent' => self::agent(),
            'details' => $details !== null ? mb_substr($details, 0, 500) : null,
        ]);
    }

    private static function agent(): ?string
    {
        $agent = request()->userAgent();

        return $agent !== null ? mb_substr($agent, 0, 500) : null;
    }
}
