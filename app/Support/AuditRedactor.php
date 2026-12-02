<?php

declare(strict_types=1);

namespace App\Support;

/** Lista central de campos que nunca deben llegar a auditoría ni a logs (RF-AUD-02). */
final class AuditRedactor
{
    public const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'nip', 'nip_hash', 'token', 'token_hash',
        'code', 'code_hash', 'remember_token', 'secret', 'uuid', 'device_token',
    ];

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }
}
