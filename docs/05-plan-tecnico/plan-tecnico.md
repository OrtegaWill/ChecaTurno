# Plan técnico

**Estado:** Propuesto · **Versión:** 0.1
Cada fase termina con un pull request revisable, pruebas Pest verdes (solo las afectadas mientras se itera), `pint` y `phpstan` limpios, y las especificaciones actualizadas si cambió algo.

## Fase 1 · Preparación y especificaciones (esta entrega)

| Actividad | Resultado |
|---|---|
| Repositorio | Existe `OrtegaWill/ChecaTurno`; `CLAUDE.md` y skills (PR #1) |
| Estructura SDD | `docs/` con visión, alcance, arquitectura, datos, specs, plan, decisiones, investigación |
| Revisión del SQL | 18 hallazgos y DDL revisado, probado en MariaDB 10.11 |
| Hosting | Lista de verificación H1–H12 (pendiente de datos reales) |
| Arquitectura y convenciones | `arquitectura-inicial.md`, ADR |
| Roles, reglas, decisiones | SPEC-01…08, `decisiones-pendientes.md` |

**Criterio de aceptación:** reglas principales documentadas sin contradicciones relevantes → ver el registro de contradicciones C1–C12 y la revisión de consistencia en el PR.

## Fase 2 · Estructura del sistema y seguridad

**Pre-requisito:** D-1 (hosting). **Specs:** SPEC-01, SPEC-02, SPEC-08 §1.

1. Crear proyecto Laravel (13 o 12), Pest, Pint, Larastan, Laravel Boost, `composer audit` en CI. Workflow de GitHub Actions (tests, pint, phpstan).
2. Configurar MySQL; `app.timezone = UTC`; clase `CompanyTime`; `lang/es`.
3. Migraciones de `roles`, `users`, `audit_logs`, `security_events`, `system_settings` y siembra.
4. Autenticación (login, logout, reset, cambio) con Bootstrap; comando `checaturno:create-admin`.
5. Roles y permisos: `config/permissions.php`, middleware, Policies; pruebas de toda la matriz.
6. Layouts y navegación por rol (admin, supervisor, empleado).
7. Dashboard administrativo (estructura y tarjetas).
8. Auditoría: servicio `Audit::record`, redactor, modelo inmutable; manejador de errores con identificador de incidente; canal de logs.
9. Cabeceras de seguridad y política de contraseñas.

**Aceptación:** cada usuario accede solo a lo permitido por su rol (CA-ROL-01…06, CA-AUT-01…06).

**Estado de implementación (PR de Fase 2):** hechos los puntos 1 a 9. Larastan y CA-ROL-02/03 con el filtro por equipo se completaron en la Fase 3. Bloqueo por 5 intentos con espera creciente (RNF-AUT-03) se implementó con ventana fija de 1 minuto.

## Fase 3 · Empleados y configuración

**Specs:** SPEC-03. Migraciones: `departments`, `positions`, `employees`, `work_schedules`, `work_schedule_days`, `employee_schedule_assignments`, `holidays`.
Entregas: CRUD empleados con NIP, catálogos, horarios y asignaciones sin traslape, festivos con siembra, pantalla de configuración (nombre de empresa y ubicación, comida, parámetros), invalidación de caché.
**Aceptación:** el administrador registra empleados y configura horarios sin modificar código (CA-EMP-01…04, CA-CFG-01/02, CA-FES-01/02).

**Estado de implementación (PR de Fase 3):** hecho todo lo anterior más `employees.supervisor_id` con `Employee::scopeVisibleTo` y `EmployeePolicy` (CA-ROL-02/03), Larastan instalado (nivel 6, `parseModelCastsMethod`) y un encabezado de reloj (`/reloj`, `/reloj/encabezado`) alimentado por la configuración. Quedan a cargo de fases posteriores, con ganchos ya puestos: la consulta de jornadas abiertas (`OpenShifts`, Fase 5) y la verificación de checadas para la inmutabilidad del número (`Employee::hasPunches`, Fase 5); el cambio de NIP en el primer uso y el bloqueo por intentos (Fase 5). Restablecer el NIP desde la ficha ya los reinicia. El CI ejecuta `vendor/bin/phpstan analyse`.

## Fase 4 · Computadoras autorizadas (crítica)

**Specs:** SPEC-04. Migraciones: `authorized_devices`, `device_activation_codes`.
Entregas: módulo de administración, códigos, ruta pública de activación con límites, middleware `EnsureAuthorizedDevice`, cookie, estados y acciones (desactivar, revocar, reautorizar), vista de equipos sin credenciales, eventos de seguridad, alerta.
**Obligatorio:** revisión con la skill `security-audit`, prueba de cabeceras de cookie, prueba de "grep" de credenciales en HTML y logs.
**Aceptación:** los 5 criterios de la fase (CA-DEV-01…10).

## Fase 5 · Reloj checador y asistencia

**Specs:** SPEC-05, SPEC-06 (§1 a §5, §8). Migraciones: `attendance_records`, `incident_types`, `attendance_incidents`.
Entregas: pantalla del reloj según el mockup vigente (Bootstrap), `GET /checador/hora`, `POST /checador/registrar`, acciones `RecordPunch`, `PunchSequence`, `ComputeWorkedTime`, evaluación diaria programada, incidencias automáticas, cambio de NIP en primer uso, pruebas de concurrencia (dos solicitudes simultáneas) y de idempotencia, prueba con Playwright del flujo completo.
**Aceptación:** CA-CHK-01…13, CA-ASI-01…11.

**Estado de implementación (PR de Fase 5):** hecho `attendance_records` (inmutable por modelo, único por empleado/fecha/secuencia y por `client_request_id`), `incident_types`, `attendance_incidents` y `attendance_day_evaluations`; la pantalla del reloj en `/reloj` (rutas `/reloj/hora` y `/reloj/registrar`, no `/checador/*`) con JavaScript en `resources/js/clock.js` (la CSP prohíbe scripts en línea); `RecordPunch` (equipo → límite de intentos → NIP → secuencia e intervalo → registro, transacción con bloqueo, idempotencia, cambio de NIP en el primer uso, bloqueo por intentos); `PunchSequence`, `ComputeWorkedTime`, `WorkdayPlan`; cierre diario `attendance:evaluate` (cada minuto, idempotente, recupera 14 días) con `LATE`, `ABSENCE`, `MISSING_PUNCH`, `EARLY_EXIT`, `OPEN_SHIFT_CLOSED`, `HOLIDAY_WORKED`, `REST_DAY_WORKED`; `clock:check-drift` (RN-TIE-01). Cierra además los pendientes de la Fase 4: `device_id` en cada checada (CA-DEV-10), marca de cambio anómalo de IP y recordatorio mensual de revisión de equipos. Quedan para la Fase 6: justificación por vacaciones y permisos (`DayCoverage` devuelve `false` hasta entonces), `VOID`/correcciones (`effective` = todas las checadas) y las llaves foráneas `vacation_request_id` y `permission_request_id`. No se hizo la prueba con Playwright; el flujo completo está cubierto con pruebas de característica.

## Fase 6 · Incidencias, vacaciones, permisos y portal

**Estado de implementación (PR de Fase 6):** hecho `attendance_corrections`, `vacation_balances`, `vacation_balance_movements`, `vacation_requests` y `permission_requests` con las llaves foráneas de `attendance_incidents`; bandeja de incidencias (`/incidencias`: filtros, justificar, rechazar, incidencias manuales); solicitudes del empleado (`/mi/vacaciones`, `/mi/permisos`), bandeja de solicitudes y calendario de ausencias para quien autoriza (`/solicitudes`, `/calendario-vacaciones`); saldos del administrador (`/admin/saldos-vacaciones`); correcciones de checadas (`/correcciones`: el supervisor propone, el administrador aprueba, o se aprueba en el mismo acto si propone el administrador); `DayCoverage` real, `effective()` en el cálculo, el cierre y la secuencia del reloj, y recálculo del día tras una corrección (RF-ASI-04). Incluye la salida directa con comida activada (ADR-011). Pendiente: RN-COR-06 (Fase 7), correo opcional al supervisor (RF: «bandeja en pantalla» cubierta) y la prueba con Playwright. Ver D-10 y D-11.

**Specs:** SPEC-06 (§5, §7), SPEC-07. Migraciones: `attendance_corrections`, `vacation_*`, `permission_requests`.
Entregas: bandeja de incidencias, justificaciones, correcciones con aprobación, saldos y solicitudes, calendario, portal del empleado.
**Aceptación:** CA-VAC, CA-PER, CA-ASI-07, CA-ASI-10.

## Fase 7 · Reportes y exportaciones

**Specs:** SPEC-08. Entregas: reportes semanales con filtros, prenómina, Excel y PDF, auditoría de exportaciones, protección contra inyección de fórmulas.
**Aceptación:** CA-REP-01…06.

**Estado de implementación (PR de Fase 7):** hecho el catálogo de ocho reportes más «Mis registros» (`/reportes`, `/mi/registros`), filtros, exportación a Excel y PDF, `payroll_exports`, auditoría de cada exportación, protección contra inyección de fórmulas y el aviso RN-COR-06 (D-11). Ver SPEC-08 §5, ADR-013 y D-12. Sin horas extra (ADR-006). Pendiente: CSV (no está en la spec), pruebas manuales con datos reales de Bella Qeen y la prueba con Playwright.

## Fase 8 · Pruebas finales, despliegue y operación

Pruebas de roles completas, seguridad (OWASP con `security-audit`), rendimiento, despliegue en Hostinger, cron, respaldos con **prueba de restauración**, manual del administrador, capacitación, aviso de privacidad (D-8).

**Estado de implementación (PR de Fase 8):** hecho lo que se puede construir y probar sin el servidor real: barrido de roles sobre todas las rutas (`RoleSweepTest`, CA-ROL-06), `checaturno:preflight` (lista H1 a H12 ejecutable), `db:backup --verify` con alerta en el panel y programación diaria, revisión de seguridad y de rendimiento ([`pruebas-finales.md`](../08-operacion/pruebas-finales.md)), guía de despliegue, procedimiento de respaldos y restauración, manual del administrador con plan de capacitación y borrador del aviso de privacidad ([`08-operacion/`](../08-operacion/)). **Pendiente y no automatizable:** confirmar el plan de Hostinger (D-1), el despliegue real y su verificación, la **prueba de restauración** con datos reales (bitácora vacía), la capacitación, la validación legal del aviso de privacidad (D-8) y la prueba con Playwright (arrastrada desde las Fases 5 a 7). Ver D-13.

## Orden y dependencias

```
F1 specs ─► F2 base ─► F3 empleados ─► F4 equipos ─► F5 checador ─► F6 solicitudes ─► F7 reportes ─► F8 liberación
                           └─ el dashboard (F2) se completa con datos en F3–F6
```

Primera entrega útil de punta a punta (recomendación del material original): F2 + F3 + F4 + F5.

## Definición de terminado (todas las fases)

- [ ] Requisitos de la fase implementados y trazados a pruebas Pest.
- [ ] `vendor/bin/pint --dirty`, `phpstan` y pruebas afectadas pasan.
- [ ] Sin datos personales ni credenciales en logs, auditoría ni interfaz (según corresponda).
- [ ] Cambios sobre autenticación, permisos, dispositivos, exportaciones o datos personales revisados con `security-audit`.
- [ ] Documentación actualizada (specs, ADR, README de `docs/`).
- [ ] Migraciones reversibles y probadas con datos de ejemplo.

## Riesgos técnicos y respuesta

| Riesgo | Respuesta |
|---|---|
| El hosting no ofrece PHP 8.3 o cron | D-1; Laravel 12; frecuencia de cron mínima disponible |
| MariaDB en vez de MySQL | DDL compatible con ambos; pruebas en MariaDB (ya validado) |
| Tareas programadas atrasadas | Recuperación de hasta 14 días y alerta (RF-ASI-05) |
| Exportación lenta en hosting compartido | Bloques, por semana, ADR-009 |
| Complejidad de las correcciones | Alcance `effective()` central y pruebas de secuencia |

**Estado de implementación (Playwright, T-6):** cerrada la prueba de extremo a extremo arrastrada desde las Fases 5 a 8: reloj (activar equipo y checar con NIP), vacaciones, corrección de checada y exportación de reporte. Ver [`pruebas-finales.md`](../08-operacion/pruebas-finales.md) §6.
