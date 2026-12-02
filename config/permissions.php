<?php

declare(strict_types=1);

/*
 * Mapa único de permisos (SPEC-01, RN-ROL-07). Cada permiso indica qué alcance tiene cada rol:
 *   'all'  = permitido sobre todo el sistema
 *   'team' = solo sobre su equipo (empleados con supervisor_id = su ficha; Employee::scopeVisibleTo y EmployeePolicy)
 *   'own'  = solo lo propio
 * Un rol ausente de la lista no tiene el permiso.
 */

return [
    'account.manage' => ['ADMIN' => 'all', 'SUPERVISOR' => 'own', 'EMPLOYEE' => 'own'],
    'dashboard.admin' => ['ADMIN' => 'all'],
    'dashboard.team' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'self.view' => ['ADMIN' => 'own', 'SUPERVISOR' => 'own', 'EMPLOYEE' => 'own'],
    'requests.create' => ['ADMIN' => 'own', 'SUPERVISOR' => 'own', 'EMPLOYEE' => 'own'],
    'requests.cancel' => ['ADMIN' => 'own', 'SUPERVISOR' => 'own', 'EMPLOYEE' => 'own'],
    'requests.review' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'employees.view' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'employees.manage' => ['ADMIN' => 'all'],
    'catalogs.manage' => ['ADMIN' => 'all'],
    'schedules.manage' => ['ADMIN' => 'all'],
    'holidays.manage' => ['ADMIN' => 'all'],
    'settings.manage' => ['ADMIN' => 'all'],
    'balances.manage' => ['ADMIN' => 'all'],
    'incidents.view' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team', 'EMPLOYEE' => 'own'],
    'incidents.review' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'incidents.create' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'corrections.propose' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'corrections.approve' => ['ADMIN' => 'all'],
    'reports.view' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'reports.export' => ['ADMIN' => 'all', 'SUPERVISOR' => 'team'],
    'payroll.export' => ['ADMIN' => 'all'],
    'devices.manage' => ['ADMIN' => 'all'],
    'audit.view' => ['ADMIN' => 'all'],
    'users.manage' => ['ADMIN' => 'all'],
];
