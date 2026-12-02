# ChecaTurno

Plataforma mexicana de control de asistencia y registro de jornada laboral: entradas y salidas (comida configurable, deshabilitada al inicio), horarios, incidencias (faltas, retardos, permisos, vacaciones) y reportes de horas para la prenómina.

## Stack
- PHP 8.3+ con `declare(strict_types=1);` en todos los archivos nuevos.
- Laravel 13 (12 si el hosting no ofrece PHP 8.3; ver `docs/06-decisiones`), Blade + Bootstrap 5 + JavaScript simple. Monolito, sin API ni SPA.
- MySQL 8 o MariaDB compatible (InnoDB, `utf8mb4`). `app.timezone` = `UTC`; la zona de la empresa (`America/Mexico_City`) es el ajuste `timezone` y se aplica con `CompanyTime` al mostrar y al calcular la fecha laboral.
- Pruebas con Pest. Formato con Laravel Pint. Análisis estático con Larastan (PHPStan).
- Laravel Boost instalado como dependencia de desarrollo: usa su `search-docs` para confirmar la API de la versión instalada antes de escribir código dependiente de versión.

## Especificaciones (SDD)
- La fuente de verdad está en `docs/` (índice en `docs/README.md`). Antes de programar una funcionalidad lee su `SPEC-xx`; si el código y la spec difieren, corrige uno de los dos en el mismo PR.
- Cita los IDs de requisito (`RF-DEV-04`) en commits, PR y nombres de pruebas.
- Decisiones pendientes de confirmar: `docs/06-decisiones/decisiones-pendientes.md`. No inventes reglas de negocio fuera de las specs.

## Idioma
- Interfaz, mensajes de validación y textos para el usuario en español de México (`lang/es`).
- Código, nombres de clases, tablas y columnas en inglés (`attendance_records`, `shifts`, `incidents`).

## Reglas del dominio
- Una checada nunca se edita ni se borra: las correcciones se registran como un ajuste con autor, motivo y fecha, para conservar el historial ante una auditoría o revisión laboral.
- Registrar una checada va dentro de una transacción con bloqueo, para que dos checadas simultáneas del mismo empleado no se dupliquen.
- Los cálculos de horas trabajadas y retardos viven en clases de dominio (Actions o Services) con pruebas unitarias, no en controladores ni vistas.
- **No existen horas extra** (decisión de negocio, ADR-006): ni tablas, ni reglas, ni columnas en reportes. Solo horas trabajadas, programadas y su diferencia informativa. Confirma con Will cualquier regla legal (LFT) antes de codificarla.
- Roles: Administrador (control total), Supervisor (su equipo y autorizaciones) y Empleado (funciones personales y checador). Toda acción pasa por una Policy; matriz en SPEC-01.
- La hora de una checada la genera siempre el servidor; ninguna ruta acepta hora del navegador. Ninguna credencial (token, hash, UUID, código) se muestra en la interfaz, logs ni auditoría.
- Datos personales protegidos por la LFPDPPP: nada de datos de empleados en logs, y las exportaciones de prenómina requieren permiso explícito.

## Cómo trabajar
1. Para cualquier cambio de más de un archivo, primero un plan (`laravel-writing-plans`), luego ejecutarlo por pasos (`laravel-executing-plans`).
2. Prueba primero con Pest (`laravel-tdd-with-pest`); corre solo las pruebas afectadas mientras iteras.
3. Antes de dar algo por terminado: `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse` y las pruebas relevantes.
4. Revisión final con `laravel-code-review-requests`; cambios que toquen autenticación, permisos, exportaciones o datos personales también con `security-audit`.

## Skills
- Activas en `.claude/skills/`: el núcleo para este proyecto.
- Disponibles en `.claude/skills-disponibles/` (no se cargan). Para activar una, muévela a `.claude/skills/`.
- Las skills oficiales de Laravel Boost se generan con `php artisan boost:install` y conviven en `.claude/skills/`.
