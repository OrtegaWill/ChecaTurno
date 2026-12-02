# Registro de decisiones de arquitectura (ADR) y contradicciones resueltas

**Estado:** Propuesto · Cada decisión indica el material de origen que cambia. Will autorizó adaptar reglas; aquí queda el porqué.

## Contradicciones encontradas en el material de origen y su resolución

| # | Contradicción | Resolución | ADR |
|---|---|---|---|
| C1 | `FUNCIONAMIENTO.MD`: **una única** PC autorizada ↔ hoja de ruta Fase 4: **varias PC** simultáneas | Varias PC, sin asociar empleados a equipos | ADR-007 |
| C2 | Mockup antiguo muestra el **UUID** en pantalla ↔ requisito "ninguna credencial expuesta en la interfaz" | Se usa el mockup moderno; UUID interno y no visible | ADR-007 |
| C3 | `Arquitectura.md`: Laravel 12 ↔ nota del propio material: evaluar Laravel 13 para PHP 8.3 | Laravel 13 si el hosting tiene PHP 8.3; si no, 12 | ADR-002 |
| C4 | `CLAUDE.md` (PR #1): horas extra dobles/triples y rol "administrador de RR. HH." ↔ proyecto: **horas extra no aplican**, roles Administrador/Supervisor/Empleado | Se corrige `CLAUDE.md` en este PR | ADR-006 |
| C5 | `CLAUDE.md`: zona de la app `America/Mexico_City` y guardar UTC ↔ Laravel escribe en la zona de `app.timezone` | `app.timezone = UTC`; zona de empresa como ajuste | ADR-003 |
| C6 | Hoja de ruta: "conexión segura entre **API** y MySQL" ↔ arquitectura: monolito **sin API** | Monolito; no hay API | ADR-001 |
| C7 | Requisitos: asociar computadora a "uno o varios empleados" ↔ funcionamiento: sin asociación | Sin asociación | ADR-007 |
| C8 | Arquitectura: tabla `permissions` ↔ SQL sin ella ↔ 3 roles fijos | Roles fijos + Policies; sin tabla | ADR-005 |
| C9 | SQL: `enable_meal_break` y `attendance_mode` duplicados | Una sola: `meal_break_enabled` | — |
| C10 | Requisitos y README hablan de "descansos" y comida ↔ configuración inicial: sin comida | Comida **preparada pero deshabilitada** | — |
| C11 | Requisitos: "sincronizar el reloj mediante NTP" ↔ hosting compartido no lo permite | Responsabilidad del proveedor + verificación de desviación desde la aplicación | ADR-003 |
| C12 | Reportes "diario, semanal o quincenal" ↔ confirmado: principalmente **semanales** | Semanal lunes–domingo, con rango libre | — |

## ADR-001 · Monolito Laravel con Blade y Bootstrap 5

**Decisión:** una sola aplicación Laravel con vistas Blade, Bootstrap 5 y JavaScript simple; sin API pública, SPA ni microservicios.
**Porqué:** 10 empleados y hosting compartido; menos piezas, menor costo y mantenimiento. **Consecuencia:** futuras apps móviles requerirían una API (fuera de alcance).

## ADR-002 · Versión de Laravel

**Decisión:** Laravel 13 con PHP 8.3+ si el plan lo permite; si no, Laravel 12. El diseño no depende de funciones exclusivas de una versión (Laravel Boost confirma la API instalada). **Pendiente:** D-1.

## ADR-003 · Tiempo: servidor, UTC y zona de empresa

**Decisión:** la hora la genera el servidor; se guarda en UTC (`app.timezone = UTC`, columnas `DATETIME`); la zona de la empresa (ajuste `timezone`) se usa para presentar y para calcular la fecha laboral con `CompanyTime`.
**Porqué:** inmune al reloj de la PC; evita errores por mezclar zonas; correcto si la zona cambia. **Costo:** toda presentación pasa por `CompanyTime`; una regla de revisión lo verifica.

## ADR-004 · Autenticación propia con primitivas de Laravel

**Decisión:** controladores y vistas Bootstrap propios sobre el guard de sesión, el broker de contraseñas y `RateLimiter`; sin Breeze/Jetstream.
**Porqué:** los kits oficiales usan Tailwind o Livewire; la arquitectura exige Bootstrap. La superficie es pequeña (login, reset, cambio). **Alternativa descartada:** `laravel/ui` (en mantenimiento limitado).

## ADR-005 · Roles fijos y Policies

**Decisión:** 3 roles en `roles`, un rol por usuario, permisos definidos en `config/permissions.php` y aplicados con Gates/Policies; sin tabla `permissions` ni paquete de roles.
**Porqué:** los 3 roles están definidos por el negocio; un editor de permisos añade complejidad sin necesidad. **Revisar si:** se piden roles personalizados.

## ADR-006 · Sin horas extra

**Decisión:** no existe el concepto de horas extra (ni tabla, ni reglas, ni reportes); solo horas trabajadas, programadas y su diferencia informativa, más marcas de festivo/descanso trabajado.
**Porqué:** decisión de negocio de Bella Qeen. **Consecuencia:** no se aplican los cálculos de 9 h semanales/triples de la LFT; si algún día se piden, es una especificación nueva.

## ADR-007 · Computadoras autorizadas: código de activación y cookie con token

**Decisión:** varias PC; activación por código de un solo uso; credencial = token aleatorio de 256 bits en cookie `__Host-` `HttpOnly`/`Secure`/`SameSite=Strict`; en BD solo su SHA-256; validación en cada solicitud sin caché; estados `ACTIVE/DISABLED/REVOKED`; sin exponer ninguna credencial. Ver SPEC-04.
**Porqué:** un navegador no puede probar identidad física; esta es la mejor garantía razonable sin certificados. **Alternativas:** solo IP (falsificable/cambiante), UUID en JavaScript (copiable), certificado de cliente por PC (mayor garantía, mayor costo operativo; evaluable si se exige más seguridad).

## ADR-008 · Checadas inmutables y correcciones como movimientos

**Decisión:** `attendance_records` sin `UPDATE`/`DELETE`; `attendance_corrections` con tipos `VOID`, `REPLACEMENT`, `MANUAL_ENTRY`, `ANNOTATION`; consultar siempre las checadas *efectivas*.
**Porqué:** integridad probatoria ante revisión laboral. **Costo:** consultas con alcance `effective()`.

## ADR-009 · Exportaciones

**Decisión:** `maatwebsite/excel` para `.xlsx` y `dompdf` para PDF; sin herramientas que requieran binarios externos.
**Porqué:** compatibilidad con hosting compartido. **Revisar si:** el volumen crece o H2 falla.

## ADR-010 · Concurrencia de checadas

**Decisión:** transacción + `lockForUpdate` sobre la fila del empleado + `sequence_no` único por empleado y fecha laboral + `client_request_id`.
**Porqué:** evita duplicados incluso con dos PC y doble clic; la restricción única es la última defensa.

## ADR-011 · Salida directa con registro de comida activado

**Decisión:** con `meal_break_enabled = 1`, tras una `ENTRY` se permiten `MEAL_START` y `EXIT`; la comida es opcional. Tras `MEAL_START` solo `MEAL_END`; tras `MEAL_END` solo `EXIT`. Una `MEAL_START` sin `MEAL_END` sigue siendo `MISSING_PUNCH`.
**Porqué:** un empleado que olvida o no toma la comida no debe quedar bloqueado para checar su salida. **Costo:** no se detecta una comida omitida; el tiempo trabajado no descuenta comida en esa jornada.

## ADR-012 · Correcciones y justificaciones (Fase 6)

**Decisión:** una checada es *efectiva* mientras no exista una corrección `APPROVED` de tipo `VOID` o `REPLACEMENT` que la apunte (`AttendanceRecord::effective()`). Proponer valida la secuencia (RN-COR-03) y no cambia nada; aprobar crea la checada nueva (`ADMIN_CORRECTION`), valida de nuevo y rehace el día si ya estaba evaluado: las incidencias del sistema cuya condición ya no se cumple pasan a `CLOSED` con nota. Las vacaciones y permisos aprobados justifican las incidencias abiertas que cubren y hacen nacer `JUSTIFIED` las nuevas (`DayCoverage`).
**Porqué:** historial íntegro y cálculo siempre derivable de las checadas efectivas.

## ADR-013 · Los reportes son una tabla calculada, no una consulta por formato (Fase 7)

**Decisión:** cada reporte se calcula una vez como `ReportTable` (texto ya formateado: `HH:MM`, `dd/mm/aaaa`) a partir de checadas efectivas, horarios, incidencias vigentes (no `CLOSED`), solicitudes aprobadas y correcciones aprobadas (`AttendanceMatrix`, por bloques de consultas, no por empleado y día). La pantalla, el Excel y el PDF solo dibujan esa tabla. Sin tabla de reportes ni caché. Las exportaciones de prenómina quedan en `payroll_exports` (D-11) y todas en auditoría.
**Porqué:** CA-REP-03 (el archivo coincide con la pantalla) es verdadero por construcción y el alcance por rol se decide en un solo lugar. **Costo:** los reportes no guardan una «foto»: si cambian los datos, otro cálculo da otro resultado; por eso existe el aviso de periodo ya exportado. **Revisar si:** un reporte de > 93 días o muchos empleados pasa de tiempo en hosting compartido (dividir por semanas, RF-EXP-03).

## ADR-014 · Operación: respaldo propio y verificación de despliegue como comandos (Fase 8)

**Decisión:** `php artisan db:backup` genera un volcado comprimido (`mysqldump`, contraseña por variable de entorno, permisos `600`, retención configurable) en `storage/app/private/backups`, se programa diario, verifica su contenido con `--verify` y, si falla, deja el evento `BACKUP_FAILED` que el dashboard del administrador muestra como alerta. `php artisan checaturno:preflight` ejecuta la lista H1 a H12 que se puede comprobar desde la propia aplicación y termina con error si algo bloquea la liberación. La copia fuera del servidor y la prueba de restauración son procedimientos humanos documentados.
**Porqué:** el hosting compartido no garantiza respaldos restaurables; un comando propio, probado y alertado es la mínima defensa para datos laborales que no se pueden regenerar. **No se hizo:** descarga del respaldo desde la web (ampliaría la superficie de ataque sobre datos personales); respaldos hacia nubes de terceros (requiere decidir el proveedor y el aviso de privacidad). **Revisar si:** el hosting no ofrece `mysqldump` (se usa el respaldo del plan y phpMyAdmin) o el volumen de datos hace lento el volcado.
