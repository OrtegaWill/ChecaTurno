<?php

declare(strict_types=1);

namespace App\Support;

/** Red "habitual" de un equipo (SPEC-04 §5.2): el /24 de una IPv4 o el /48 de una IPv6. */
final class DeviceNetwork
{
    public static function of(?string $ip): ?string
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 4) {
            return substr($ip, 0, (int) strrpos($ip, '.')).'.0/24';
        }

        $prefix = substr($packed, 0, 6).str_repeat("\0", 10);

        return (string) inet_ntop($prefix).'/48';
    }
}
