# Modelo de datos revisado

**Estado:** Propuesto · **Versión:** 0.1
**DDL de referencia:** [`schema-referencia.sql`](schema-referencia.sql). El esquema real se crea con **migraciones de Laravel** en la Fase 2 en adelante; este SQL documenta el resultado esperado y no se ejecuta en producción. El original sigue en [`original/`](original/checaTurno_modelo_relacional_mysql.sql).

## 1. Revisión del SQL original

El modelo original (MySQL 8, 17 tablas) es sólido: UTC para instantes, hash de NIP y de credencial, llaves e índices razonables, checadas con `ON DELETE RESTRICT`. Se encontraron los problemas siguientes, todos resueltos en el modelo revisado.

| # | Hallazgo | Gravedad | Resolución |
|---|---|---|---|
| 1 | `device_authorizations` modela **una** PC (estado `PENDING/ACTIVE/REVOKED/BLOCKED`) pero la Fase 4 exige varias PC simultáneas, códigos de activación, desactivar y reautorizar | Alta | Tabla `authorized_devices` (varias) y `device_activation_codes` (códigos de un solo uso con caducidad) |
| 2 | `credential_hash VARCHAR(255)` sugiere un hash lento (bcrypt) para un token aleatorio; no se puede buscar por hash lento | Alta | Token de 256 bits aleatorios; se guarda `SHA-256` en `token_hash CHAR(64)` único e indexado (buscable); el UUID queda como identificador público interno, nunca como secreto |
| 3 | `attendance_corrections.attendance_record_id` es obligatorio: no se puede corregir una **checada omitida** (no existe fila original) | Alta | Se vuelve nullable, se agregan `employee_id`, `work_date`, tipo `MANUAL_ENTRY` y `resulting_record_id` |
| 4 | Nada impide a nivel de BD dos checadas simultáneas con la misma secuencia | Media | `sequence_no` + `UNIQUE (employee_id, local_work_date, sequence_no)` además del bloqueo transaccional |
| 5 | Sin protección contra doble envío del formulario | Media | `client_request_id` único por empleado |
| 6 | `system_settings` duplica `enable_meal_break` y `attendance_mode` | Baja | Una sola llave canónica `meal_break_enabled`; se elimina `attendance_mode` |
| 7 | `work_schedules` tiene una sola hora de entrada y salida para todos los días y días en texto `'1,2,3'` | Media | `work_schedule_days` con hora por día de la semana (por ejemplo sábado corto) y soporte de jornada nocturna |
| 8 | No existe relación empleado → supervisor, imprescindible para "consulta de empleados a su cargo" | Alta | `employees.supervisor_id` (autorreferencia) |
| 9 | Sin control de intentos fallidos de NIP | Alta | `failed_nip_attempts`, `nip_locked_until`, `nip_must_change`, `nip_changed_at` en `employees` |
| 10 | No hay dónde registrar intentos desde equipos no autorizados (Fase 4, requisito de seguridad) | Alta | Tabla `security_events` |
| 11 | La tabla `permissions` de la arquitectura original no existe en el SQL | Media | Decisión: roles fijos + Policies; sin tabla de permisos en v1 (ADR-005) |
| 12 | Tipos de incidencia incompletos (falta salida anticipada, jornada abierta cerrada por el sistema) | Media | Se agregan `EARLY_EXIT` y `OPEN_SHIFT_CLOSED` |
| 13 | Una incidencia automática podría duplicarse si el cierre diario corre dos veces | Media | `UNIQUE (employee_id, incident_date, incident_type_id)` para incidencias automáticas (`source = SYSTEM`) |
| 14 | Una solicitud aprobada de vacaciones podría descontar saldo dos veces | Media | Un movimiento `VACATION_USE` por solicitud (`UNIQUE` sobre solicitud y tipo) |
| 15 | `employees.email` único y nulo a la vez, y el usuario guarda otro correo | Baja | El correo de acceso vive solo en `users`; en `employees` queda contacto opcional sin unicidad |
| 16 | Sin ubicación ni nombre de empresa en configuración | Media | Llaves `company_name`, `company_location` en `system_settings` |
| 17 | `TIMESTAMP` con `ON UPDATE` en tablas con historial | Baja | Se usa `DATETIME` UTC para instantes con significado; `created_at/updated_at` de Laravel se mantienen |
| 18 | Roles con nombres `ADMIN/SUPERVISOR/EMPLOYEE` | — | Se conservan como claves técnicas (`ADMIN`, `SUPERVISOR`, `EMPLOYEE`); etiquetas en español en la interfaz |

**Verificación:** el DDL de referencia se ejecutó sin errores en MariaDB 10.11 (crea 22 tablas y siembra roles, 14 ajustes y 8 tipos de incidencia). No se probó aún en MySQL 8; el DDL evita funciones exclusivas de MySQL. Nota de diseño: en `attendance_incidents`, las incidencias del sistema usan `auto_key` no nulo (cadena vacía o id de la checada) porque un `UNIQUE` con `NULL` permitiría duplicados.

No se modifica: modelo de vacaciones (saldo + movimientos), solicitudes de permisos, catálogos de departamentos y puestos, `holidays`, `audit_logs`, FKs `RESTRICT` sobre historial.

## 2. Diagrama entidad-relación (simplificado)

```mermaid
erDiagram
    roles ||--o{ users : "tiene"
    employees |o--o| users : "cuenta opcional"
    employees }o--o| departments : "pertenece"
    employees }o--o| positions : "ocupa"
    employees }o--o| employees : "supervisor"
    work_schedules ||--|{ work_schedule_days : "define"
    employees ||--o{ employee_schedule_assignments : "tiene"
    work_schedules ||--o{ employee_schedule_assignments : "se asigna"
    authorized_devices ||--o{ device_activation_codes : "se activa con"
    authorized_devices ||--o{ attendance_records : "registra"
    employees ||--o{ attendance_records : "checa"
    attendance_records ||--o{ attendance_corrections : "corrige"
    employees ||--o{ attendance_incidents : "genera"
    incident_types ||--o{ attendance_incidents : "clasifica"
    employees ||--o{ vacation_balances : "saldo"
    vacation_balances ||--o{ vacation_balance_movements : "movimientos"
    employees ||--o{ vacation_requests : "solicita"
    employees ||--o{ permission_requests : "solicita"
    users ||--o{ audit_logs : "actúa"
    authorized_devices ||--o{ security_events : "intentos"
```

## 3. Diccionario resumido de tablas

| Tabla | Propósito | Notas clave |
|---|---|---|
| `roles` | Catálogo fijo de 3 roles | Sembrado; no editable |
| `users` | Cuentas de acceso al panel y portal | `employee_id` nulo para administradores sin ficha; `last_login_at` |
| `employees` | Ficha laboral | `employee_code` único e inmutable con historial; `nip_hash`; `supervisor_id`; baja lógica por `status` |
| `departments`, `positions` | Catálogos | Activar/desactivar, sin borrar |
| `work_schedules` | Plantilla de horario (nombre, tolerancia) | |
| `work_schedule_days` | Hora de entrada y salida por día ISO | Fin menor que inicio = termina al día siguiente |
| `employee_schedule_assignments` | Horario asignado con vigencia | Sin traslape por empleado (validado en app, en transacción) |
| `holidays` | Días festivos | Fecha única; `is_paid` |
| `authorized_devices` | Computadoras autorizadas | `token_hash`; estados `ACTIVE`, `DISABLED`, `REVOKED`; nunca se expone token ni hash |
| `device_activation_codes` | Códigos de un solo uso | `code_hash`, caducidad, usado por qué equipo |
| `attendance_records` | Checadas originales, **inmutables** | `sequence_no`, `local_work_date`, `source`, `client_request_id` |
| `attendance_corrections` | Anulaciones, sustituciones, altas manuales, anotaciones | Motivo obligatorio; aprobación |
| `attendance_incidents` | Retardos, faltas, omisiones, etc. | Origen `SYSTEM` o `MANUAL`; estados `OPEN/JUSTIFIED/REJECTED/CLOSED` |
| `incident_types` | Catálogo de incidencias | |
| `vacation_balances`, `vacation_balance_movements`, `vacation_requests` | Vacaciones | Saldo capturado por el administrador; todo cambio deja movimiento |
| `permission_requests` | Permisos por rango de fecha y hora | |
| `system_settings` | Configuración clave-valor | Validación de tipo y valores permitidos en la aplicación |
| `security_events` | Intentos fallidos y eventos de seguridad | Sin credenciales; con IP y agente |
| `audit_logs` | Auditoría de cambios | `old_values`/`new_values` sin datos secretos |

## 4. Reglas de integridad que la base de datos garantiza

- Checadas y correcciones no se borran (`ON DELETE RESTRICT`).
- Un empleado no tiene dos checadas con la misma secuencia el mismo día laboral.
- `employee_code`, `token_hash`, `code_hash` y `device_uuid` son únicos.
- Fechas coherentes (`CHECK`) en asignaciones, solicitudes y permisos.
- Saldos de vacaciones no negativos.

## 5. Reglas que valida la aplicación (no las puede validar la BD sola)

- Secuencia de eventos (Entrada → Salida; con comida: Entrada → Salida a comida → Regreso → Salida).
- No traslape de asignaciones de horario por empleado.
- Un supervisor no autoriza sus propias solicitudes.
- Aprobar vacaciones valida saldo suficiente en transacción.
- Cambiar `meal_break_enabled` solo sin jornadas abiertas y con vigencia a partir del día siguiente (SPEC-03).

## 6. Datos iniciales (seeders)

- Roles `ADMIN`, `SUPERVISOR`, `EMPLOYEE`.
- Configuración: `system_name=ChecaTurno`, `company_name=Bella Qeen`, `company_location=México`, `timezone=America/Mexico_City`, `meal_break_enabled=0`, y los parámetros de asistencia con los valores propuestos en SPEC-06.
- Catálogo de incidencias.
- Primer administrador por comando `php artisan checaturno:create-admin` (nunca contraseña por defecto).
- Festivos obligatorios del año en curso (propuesta, confirmar; ver SPEC-03).
