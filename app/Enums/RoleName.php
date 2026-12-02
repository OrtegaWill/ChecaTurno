<?php

declare(strict_types=1);

namespace App\Enums;

enum RoleName: string
{
    case Admin = 'ADMIN';
    case Supervisor = 'SUPERVISOR';
    case Employee = 'EMPLOYEE';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Supervisor => 'Supervisor',
            self::Employee => 'Empleado',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Administrador: control total',
            self::Supervisor => 'Supervisor: supervisión y autorizaciones de su equipo',
            self::Employee => 'Empleado: funciones personales y checador',
        };
    }

    /** Minutos de inactividad antes de cerrar la sesión (RNF-AUT-04). */
    public function idleMinutes(): int
    {
        return $this === self::Employee ? 60 : 30;
    }

    /** Ruta de inicio del rol. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.dashboard',
            self::Supervisor => 'team.dashboard',
            self::Employee => 'me.home',
        };
    }
}
