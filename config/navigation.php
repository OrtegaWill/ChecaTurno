<?php

declare(strict_types=1);

/*
 * Navegación por permiso (SPEC-01). `route` => ruta existente; sin `route` aparece deshabilitada
 * con la fase en que se construye. Ocultar un enlace no sustituye la validación del servidor (RN-ROL-01).
 */
return [
    ['label' => 'Panel', 'route' => 'admin.dashboard', 'permission' => 'dashboard.admin'],
    ['label' => 'Panel de equipo', 'route' => 'team.dashboard', 'permission' => 'dashboard.team', 'not_for' => 'dashboard.admin'],
    ['label' => 'Mi asistencia', 'route' => 'me.home', 'permission' => 'self.view'],
    ['label' => 'Empleados', 'route' => 'admin.employees.index', 'permission' => 'employees.manage'],
    ['label' => 'Mi equipo', 'route' => 'team.employees.index', 'permission' => 'employees.view', 'not_for' => 'employees.manage'],
    ['label' => 'Departamentos', 'route' => 'admin.catalogs.index', 'params' => ['type' => 'departamentos'], 'permission' => 'catalogs.manage'],
    ['label' => 'Puestos', 'route' => 'admin.catalogs.index', 'params' => ['type' => 'puestos'], 'permission' => 'catalogs.manage'],
    ['label' => 'Horarios', 'route' => 'admin.schedules.index', 'permission' => 'schedules.manage'],
    ['label' => 'Festivos', 'route' => 'admin.holidays.index', 'permission' => 'holidays.manage'],
    ['label' => 'Configuración', 'route' => 'admin.settings.edit', 'permission' => 'settings.manage'],
    ['label' => 'Computadoras', 'route' => 'admin.devices.index', 'permission' => 'devices.manage'],
    ['label' => 'Incidencias', 'permission' => 'incidents.view', 'phase' => 6],
    ['label' => 'Solicitudes', 'permission' => 'requests.review', 'phase' => 6],
    ['label' => 'Reportes', 'permission' => 'reports.view', 'phase' => 7],
    ['label' => 'Usuarios', 'route' => 'admin.users.index', 'permission' => 'users.manage'],
    ['label' => 'Auditoría', 'route' => 'admin.audit.index', 'permission' => 'audit.view'],
    ['label' => 'Eventos de seguridad', 'route' => 'admin.security-events.index', 'permission' => 'audit.view'],
];
