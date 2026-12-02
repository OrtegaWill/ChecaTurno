# SPEC-01 · Roles y permisos

**Estado:** Propuesto · **Fase:** 2 · **Depende de:** SPEC-02

## 1. Roles

| Rol (clave) | Etiqueta | Descripción |
|---|---|---|
| `ADMIN` | Administrador | Control total del sistema |
| `SUPERVISOR` | Supervisor | Supervisión de su equipo y autorizaciones |
| `EMPLOYEE` | Empleado | Funciones personales y checador |

- Todo usuario tiene **exactamente un** rol (`users.role_id`).
- Un supervisor es también un empleado: tiene ficha y puede checar y solicitar vacaciones y permisos como cualquier empleado.
- El **equipo** de un supervisor son los empleados con `employees.supervisor_id` igual a su ficha. El administrador ve a todos.
- El **checador** (kiosco) no requiere sesión: se identifica por la computadora autorizada y el número de empleado con NIP (SPEC-05). No es un rol.
- Los roles son fijos en la versión 1. No hay editor de permisos (ADR-005).

## 2. Matriz de permisos

`A` = permitido · `E` = solo su equipo · `P` = solo lo propio · `—` = prohibido.

| Funcionalidad | Permiso | Admin | Supervisor | Empleado |
|---|---|:-:|:-:|:-:|
| Iniciar sesión, cambiar su contraseña y su NIP | `account.manage` | A | A | A |
| Dashboard administrativo completo | `dashboard.admin` | A | — | — |
| Panel de equipo (presentes, retardos, pendientes) | `dashboard.team` | A | E | — |
| Ver su propia asistencia y saldo | `self.view` | A | P | P |
| Solicitar vacaciones y permisos | `requests.create` | A | P | P |
| Cancelar su solicitud pendiente | `requests.cancel` | A | P | P |
| Autorizar o rechazar vacaciones y permisos | `requests.review` | A | E, no las propias | — |
| Ver empleados | `employees.view` | A | E | — |
| Crear, editar, desactivar empleados; restablecer NIP | `employees.manage` | A | — | — |
| Departamentos, puestos | `catalogs.manage` | A | — | — |
| Horarios y asignaciones | `schedules.manage` | A | — | — |
| Días festivos | `holidays.manage` | A | — | — |
| Configuración de empresa y asistencia | `settings.manage` | A | — | — |
| Capturar y ajustar saldos de vacaciones | `balances.manage` | A | — | — |
| Ver incidencias | `incidents.view` | A | E | P |
| Justificar o rechazar incidencias | `incidents.review` | A | E | — |
| Registrar incidencia manual | `incidents.create` | A | E | — |
| Proponer corrección de checada | `corrections.propose` | A | E | — |
| Aprobar corrección de checada | `corrections.approve` | A | — | — |
| Reportes de asistencia (semanal, retardos, faltas) | `reports.view` | A | E | — |
| Exportar Excel/PDF y resumen de prenómina | `reports.export` | A | E (solo su equipo, sin prenómina) | — |
| Resumen de prenómina de toda la empresa | `payroll.export` | A | — | — |
| Gestionar computadoras autorizadas | `devices.manage` | A | — | — |
| Ver auditoría y eventos de seguridad | `audit.view` | A | — | — |
| Gestionar usuarios y roles | `users.manage` | A | — | — |

## 3. Reglas

- **RN-ROL-01** Toda ruta protegida valida rol con middleware y, para datos concretos, con una Policy. Ocultar un botón no sustituye la validación del servidor.
- **RN-ROL-02** Un usuario no puede autorizar sus propias solicitudes, incidencias ni correcciones; las del supervisor las autoriza el administrador.
- **RN-ROL-03** Un supervisor solo ve y actúa sobre empleados de su equipo; consultar otro empleado devuelve 404 (no 403, para no revelar su existencia).
- **RN-ROL-04** El sistema siempre debe tener al menos un administrador activo; no se puede desactivar ni degradar al último.
- **RN-ROL-05** Cambiar el rol de un usuario o desactivarlo cierra sus sesiones y queda en auditoría.
- **RN-ROL-06** Un empleado dado de baja (`INACTIVE`/`TERMINATED`) no puede checar ni iniciar sesión; su historial permanece.
- **RN-ROL-07** Los permisos se definen una sola vez en `config/permissions.php` y se verifican con `Gate`; las pruebas recorren la matriz completa.

## 4. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-ROL-01 | Dado un empleado autenticado, cuando abre `/admin/*` o `/equipo/*`, entonces recibe 403 y queda un evento en auditoría de seguridad. |
| CA-ROL-02 | Dado un supervisor, cuando consulta una incidencia de un empleado de otro supervisor, entonces recibe 404. |
| CA-ROL-03 | Dado un supervisor con una solicitud propia pendiente, cuando intenta aprobarla, entonces se rechaza; el administrador sí puede aprobarla. |
| CA-ROL-04 | Dado el único administrador activo, cuando se intenta desactivarlo, entonces la operación se rechaza con mensaje claro. |
| CA-ROL-05 | Dado un usuario cuyo rol cambia, cuando tiene otra sesión abierta, entonces esa sesión deja de funcionar en la siguiente solicitud. |
| CA-ROL-06 | Para cada celda `—` de la matriz existe una prueba que verifica el rechazo. |
