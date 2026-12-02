# SPEC-02 · Autenticación, seguridad, auditoría y logs

**Estado:** Propuesto · **Fase:** 2

## 1. Autenticación del panel y del portal

Se implementa con las primitivas de Laravel (guard de sesión, `Password` broker, `RateLimiter`) y vistas Blade con Bootstrap 5, sin kit de arranque, porque los kits actuales no usan Bootstrap (ADR-004).

- **RF-AUT-01** Inicio de sesión con correo y contraseña; cierre de sesión por `POST`.
- **RF-AUT-02** Recuperación de contraseña por correo con enlace de un solo uso y caducidad de 60 minutos. Si el correo saliente no está disponible (H9), el administrador restablece contraseñas manualmente.
- **RF-AUT-03** Cambio de contraseña desde "Mi cuenta", pidiendo la contraseña actual.
- **RF-AUT-04** El primer administrador se crea con `php artisan checaturno:create-admin`; no existen credenciales por defecto.
- **RNF-AUT-01** Política de contraseña: mínimo 10 caracteres, rechazo de contraseñas comprometidas comunes (`Password::min(10)->uncompromised()` si hay salida a internet; si no, lista local), sin reglas de composición absurdas.
- **RNF-AUT-02** Hash con el controlador por defecto de Laravel (bcrypt, 12 rondas) o Argon2id si está disponible.
- **RNF-AUT-03** Límite de 5 intentos de inicio de sesión por combinación correo+IP por minuto; después, espera creciente. Mensaje genérico ("Credenciales incorrectas").
- **RNF-AUT-04** Sesión regenerada al iniciar sesión; cookie `HttpOnly`, `Secure`, `SameSite=Lax`; caducidad por inactividad de 30 minutos (administrador y supervisor) y 60 (empleado).
- **RNF-AUT-05** Todos los formularios con protección CSRF.
- **RNF-AUT-06** Desactivar un usuario invalida sus sesiones.
- **Propuesta v1.1:** autenticación de dos factores (TOTP) obligatoria para administradores.

## 2. Seguridad de aplicación

| ID | Requisito |
|---|---|
| RNF-SEG-01 | HTTPS obligatorio; redirección y `Strict-Transport-Security` |
| RNF-SEG-02 | Cabeceras: `Content-Security-Policy` restrictiva (scripts propios), `X-Content-Type-Options`, `Referrer-Policy: same-origin`, `X-Frame-Options: DENY` (el checador no debe poder incrustarse) |
| RNF-SEG-03 | Consultas por Eloquent o parámetros enlazados; Blade escapa salidas; sin `{!! !!}` sobre datos de usuario |
| RNF-SEG-04 | Validación en Form Requests con mensajes en español |
| RNF-SEG-05 | `APP_DEBUG=false` en producción; las páginas de error no revelan rutas, SQL ni variables |
| RNF-SEG-06 | Secretos solo en `.env`, fuera del directorio público y del repositorio |
| RNF-SEG-07 | Dependencias auditadas con `composer audit` en cada PR |
| RNF-SEG-08 | Exportaciones y reportes con datos personales requieren el permiso correspondiente y quedan auditados |

## 3. Auditoría

**Qué se audita (`audit_logs`):** inicio y cierre de sesión de administradores y supervisores; alta, cambio y baja de empleados, usuarios y roles; restablecimiento de NIP (sin registrar el NIP); asignación de horarios; cambios de configuración; cualquier operación con dispositivos (código creado, activado, desactivado, revocado, reautorizado); solicitudes y su resolución; saldos y movimientos de vacaciones; incidencias y su revisión; correcciones y aprobaciones; exportaciones.

- **RF-AUD-01** Cada entrada guarda usuario, acción, entidad, identificador, valores anteriores y nuevos, IP, agente y fecha.
- **RF-AUD-02** Los valores anterior y nuevo **excluyen** `password`, `nip_hash`, `token_hash`, `code_hash`, `remember_token`; una lista central `AuditRedactor` lo garantiza y tiene prueba.
- **RF-AUD-03** La escritura en auditoría ocurre en la misma transacción que el cambio; si falla la auditoría, falla el cambio.
- **RF-AUD-04** La interfaz solo permite consultar y filtrar (usuario, acción, entidad, fechas); no hay edición ni borrado. Los modelos de auditoría bloquean `update` y `delete`.
- **RF-AUD-05** Las checadas se auditan en `attendance_records` mismo (fuente, dispositivo, IP); no se duplican en `audit_logs`.
- **RF-AUD-06** Los eventos de seguridad (equipo no autorizado, NIP fallido, bloqueo, activación fallida, inicio de sesión fallido, desviación de reloj) van a `security_events`, consultables por el administrador.
- **RN-AUD-01** Retención: no se purga auditoría ni checadas en la v1 (ver D-8).

## 4. Logs técnicos

- **RNF-LOG-01** Canal diario en `storage/logs`, retención 30 días, nivel `warning` en producción.
- **RNF-LOG-02** Los logs **no** contienen datos personales de empleados, NIP, contraseñas, tokens ni códigos. Se usan identificadores numéricos.
- **RNF-LOG-03** Un manejador global de excepciones muestra una página de error amigable con un identificador de incidente (`error-ABCD1234`) que se registra en el log para soporte.
- **RNF-LOG-04** Los fallos de tareas programadas se registran y generan una alerta visible en el dashboard administrativo.

## 5. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-AUT-01 | Cuando se hacen 6 intentos de inicio de sesión fallidos en un minuto, entonces el sexto recibe limitación y nunca se revela si el correo existe. |
| CA-AUT-02 | Dado un usuario desactivado con sesión abierta, cuando hace otra solicitud, entonces se cierra su sesión. |
| CA-AUT-03 | Cuando se restablece un NIP, entonces `audit_logs` registra la acción sin el NIP ni su hash. |
| CA-AUT-04 | Dado `APP_DEBUG=false`, cuando ocurre una excepción, entonces el usuario ve el identificador de incidente y ningún detalle técnico. |
| CA-AUT-05 | Cuando un administrador intenta editar o borrar una fila de auditoría por cualquier ruta, entonces no existe ruta ni el modelo lo permite. |
| CA-AUT-06 | Una búsqueda en los logs de un NIP, token o contraseña usados en pruebas no encuentra coincidencias. |
