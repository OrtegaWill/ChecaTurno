<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * Credenciales de computadoras autorizadas (SPEC-04 §2). El token y el código de activación son
 * aleatorios de alta entropía; en la BD solo vive su SHA-256. Nada de esto se muestra ni se registra.
 */
final class DeviceCredential
{
    public const COOKIE = '__Host-ct_device';

    /** Sin 0/O/1/I para evitar confusiones al teclear. */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 8;

    /** 400 días: el máximo que permiten los navegadores (RNF-DEV-01). */
    private const COOKIE_MINUTES = 400 * 24 * 60;

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function newCode(): string
    {
        $max = strlen(self::CODE_ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /** Acepta minúsculas, espacios y guion; devuelve null si no tiene la forma de un código. */
    public static function normalizeCode(string $input): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $input));

        return preg_match('/^['.self::CODE_ALPHABET.']{'.self::CODE_LENGTH.'}$/', $code) === 1 ? $code : null;
    }

    public static function formatCode(string $code): string
    {
        return substr($code, 0, 4).'-'.substr($code, 4);
    }

    /** Cookie del dispositivo: HttpOnly, Secure, SameSite=Strict, Path=/, sin Domain (RNF-DEV-01). */
    public static function cookie(string $token): Cookie
    {
        return Cookie::create(self::COOKIE, $token, now()->addMinutes(self::COOKIE_MINUTES), '/', null, true, true, false, Cookie::SAMESITE_STRICT);
    }

    /** Resumen legible del navegador y sistema, sin guardar el agente completo. */
    public static function summarizeAgent(?string $agent): ?string
    {
        if ($agent === null || $agent === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navegador desconocido',
        };
        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'sistema desconocido',
        };

        return "{$browser} en {$system}";
    }
}
