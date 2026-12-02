# Arquitectura inicial y convenciones

**Estado:** Propuesto · **Versión:** 0.1

## 1. Estilo

Monolito Laravel renderizado en servidor. Sin API independiente, sin microservicios, sin SPA. Las pocas interacciones dinámicas (reloj en vivo, envío de la checada) usan JavaScript simple con `fetch` hacia rutas web del mismo monolito.

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.3+, Laravel 13 (alternativa Laravel 12 si el hosting no ofrece PHP 8.3; ver ADR-002) |
| Base de datos | MySQL 8 / MariaDB compatible, InnoDB, `utf8mb4` |
| Frontend | Blade, Bootstrap 5, HTML5, CSS, JavaScript; diseño adaptable (se interpreta "DWP" del documento original como *responsive web design*; confirmar, D-9) |
| Pruebas y calidad | Pest, Laravel Pint, Larastan; Playwright para flujos del checador |
| Exportaciones | Excel `.xlsx` con `maatwebsite/excel`; PDF con `dompdf` (sin binarios externos, apto para hosting compartido) |

## 2. Organización del código

Laravel estándar, con la lógica de dominio fuera de controladores y vistas:

```
app/
  Domain/                 # reglas de negocio puras, sin HTTP
    Attendance/           # RecordPunch, EvaluateDay, ComputeWorkedTime, PunchSequence
    Devices/              # IssueActivationCode, ActivateDevice, RevokeDevice, ReauthorizeDevice
    Requests/             # ApproveVacation, ApprovePermission
    Corrections/
    Reports/              # WeeklyAttendanceReport, PayrollSummary
  Http/
    Controllers/{Admin,Supervisor,Employee,Kiosk}/
    Middleware/           # EnsureAuthorizedDevice, EnsureRole, SecurityHeaders
    Requests/             # Form Requests (validación)
  Models/
  Policies/
  Support/                # CompanyTime (conversión UTC/local), Settings
database/migrations, seeders, factories
resources/views/{admin,supervisor,employee,kiosk,auth,layouts}/
lang/es/
docs/                     # esta documentación
tests/{Unit,Feature,Browser}/
```

- Controladores delgados: validan con Form Request, autorizan con Policy, delegan en una Action/Service de `Domain`.
- Cada Action tiene pruebas unitarias; las reglas de asistencia no leen la hora del sistema directamente sino de un reloj inyectable (`Clock`), para poder probarlas.

## 3. Principios técnicos obligatorios

1. **Hora solo del servidor.** `recorded_at` lo genera el backend. Ninguna ruta acepta hora del navegador.
2. **Zona horaria.** `config('app.timezone')` es `UTC` (lo que se escribe en la base de datos). La zona de la empresa vive en el ajuste `timezone` (`America/Mexico_City`) y la clase `CompanyTime` convierte al presentar y al calcular la fecha laboral. *Esto sustituye la línea de CLAUDE.md que fijaba la zona de la app en México; ver ADR-003.*
3. **Checadas inmutables.** Sin `UPDATE` ni `DELETE` sobre `attendance_records`; el modelo bloquea ambas operaciones. Las correcciones son filas nuevas.
4. **Transacción con bloqueo.** Registrar una checada: `DB::transaction` → bloquear la fila del empleado (`lockForUpdate`) → leer el último evento efectivo → validar secuencia → insertar.
5. **Autorización en el servidor.** Toda ruta pasa por middleware de rol y por Policy/Gate; nunca solo ocultando botones.
6. **Sin secretos en la interfaz ni en logs.** Tokens, hashes, NIP y contraseñas nunca se muestran, registran ni se incluyen en excepciones.
7. **Auditoría.** Todo cambio de datos sensibles (empleados, horarios, dispositivos, solicitudes, correcciones, configuración) escribe en `audit_logs` dentro de la misma transacción.
8. **Soft state, no borrado.** Empleados, horarios, dispositivos y catálogos se desactivan; no se eliminan filas con historial.

## 4. Convenciones

| Tema | Convención |
|---|---|
| Idioma | UI en español de México (`lang/es`); código, tablas y columnas en inglés |
| PHP | `declare(strict_types=1);`, tipos en parámetros y retornos, enums para estados y tipos, `final` por defecto en Actions |
| Base de datos | Tablas en plural y `snake_case`; llaves `id` `BIGINT UNSIGNED`; FK `xxx_id`; instantes en `DATETIME` UTC (no `TIMESTAMP`); fechas laborales en `DATE`; índices con prefijo `ix_`, únicos `uk_`, llaves foráneas `fk_` |
| Rutas | Panel administrativo bajo `/admin`, supervisor `/equipo`, empleado `/mi`, checador `/checador`, autenticación en `/` (`/entrar`) |
| Permisos | Nombres `módulo.acción` (`employees.manage`, `devices.revoke`); mapa único en `config/permissions.php` |
| Commits | Español, imperativo, un cambio lógico por commit; PR cita IDs de requisito (`RF-DEV-04`) |
| Pruebas | Pest; el nombre de la prueba cita el requisito; se corren solo las afectadas mientras se itera |
| Errores | Mensajes al usuario en español sin detalles técnicos; detalle técnico al log sin datos personales |
| Fechas en pantalla | `dd/mm/aaaa`, hora 24 h, zona de la empresa; la semana comienza el lunes |

## 5. Flujo del checador (visión de conjunto)

```
Navegador (PC autorizada)                     Servidor Laravel
  GET /checador  ───────────────────────────► EnsureAuthorizedDevice (cookie → hash → ACTIVE)
                  ◄───────────────────────────  Vista con nombre de empresa, ubicación, hora del servidor
  GET /checador/hora (cada 5 min, resincroniza el reloj en pantalla)
  POST /checador/registrar {número, NIP, evento, request_id}
                                                 1 valida dispositivo (en cada solicitud)
                                                 2 limita intentos y valida NIP
                                                 3 transacción + bloqueo: valida secuencia
                                                 4 inserta checada con hora del servidor
                  ◄───────────────────────────  Confirmación (nombre, evento, hora) o error genérico
```

## 6. Despliegue y operación

- Un solo entorno de producción en Hostinger y un entorno local de desarrollo; opcional un *staging* en un subdominio.
- Despliegue por Git sobre SSH (`git pull`, `composer install --no-dev -o`, `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`).
- `.env` fuera del repositorio y fuera del directorio público.
- Tareas programadas con **cron de hPanel** cada minuto: `php artisan schedule:run`. Las colas usan el controlador `database` con `queue:work --stop-when-empty` desde el planificador (no hay procesos permanentes en hosting compartido).
- Sesiones y caché en `database` o `file` (no Redis).
- Respaldos: respaldo del hosting más un volcado diario de MySQL propio (cron) copiado fuera del servidor; prueba de restauración antes de liberar.
- HTTPS obligatorio con redirección y `Strict-Transport-Security`.

## 7. Validación de capacidades del hosting

No se recibió información del plan de Hostinger contratado. Esta tabla es la **lista de verificación** que el administrador de la cuenta debe confirmar antes de iniciar la Fase 2. Las columnas "Supuesto" son lo que la arquitectura da por cierto mientras tanto.

| # | Capacidad | Por qué importa | Supuesto | Cómo verificar | Si falla |
|---|---|---|---|---|---|
| H1 | PHP 8.3 o superior seleccionable | Laravel 13 lo exige | Disponible | hPanel → Avanzado → Configuración de PHP | Usar Laravel 12 (PHP 8.2) |
| H2 | Extensiones PHP: `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `bcmath`, `curl`, `zip`, `gd` | Laravel, Excel y PDF | Disponibles | `php -m` o `phpinfo()` | Cambiar librería de exportación o de plan |
| H3 | Acceso SSH y Composer | Desplegar y migrar | Disponible (planes Premium y superiores) | hPanel → Avanzado → Acceso SSH | Despliegue por artefacto compilado vía Git/FTP; migraciones con comando `artisan` temporal |
| H4 | Cron jobs cada minuto | Cierre diario, colas | Disponible | hPanel → Avanzado → Cron Jobs | Frecuencia mínima disponible; ajustar el cierre diario |
| H5 | Motor de base de datos | El DDL asume MySQL 8; Hostinger puede ofrecer MariaDB | MySQL 8 o MariaDB 10.5+; el DDL evita funciones exclusivas de MySQL | `SELECT VERSION();` | Ajustar tipos JSON y `CHECK` |
| H6 | Raíz web apuntando a `public/` | Evitar exponer `.env` y código | Posible | Cambiar directorio raíz del dominio/subdominio | Colocar la app fuera de `public_html` con enlace simbólico del contenido de `public/` |
| H7 | HTTPS gratuito | Cookies `Secure` | Disponible | hPanel → SSL | Bloqueante: sin HTTPS no se activa el checador |
| H8 | Límites: memoria PHP ≥ 256 MB, `max_execution_time` ≥ 60 s | Exportaciones | Disponibles | Configuración de PHP | Exportar por rangos más cortos |
| H9 | Correo saliente (SMTP) | Recuperación de contraseña | SMTP del propio hosting | Crear un buzón y probar | El administrador restablece contraseñas manualmente |
| H10 | Respaldos automáticos y ubicación | Recuperación | Respaldo del plan + volcado propio | hPanel → Respaldos | Volcado propio obligatorio |
| H11 | Hora del servidor sincronizada (NTP) | Hora confiable | Responsabilidad del proveedor | Comparar `date -u` con una fuente externa | Alerta administrativa por desviación (SPEC-05) |
| H12 | Cabecera `X-Forwarded-For` / IP real del cliente | Restricción por IP y auditoría | Disponible | Revisar `REMOTE_ADDR` | Desactivar la restricción por IP |

La lista se convierte en un documento de resultados (`docs/02-arquitectura/hosting-resultados.md`) cuando se confirme el plan.

## 8. Decisiones cerradas en esta fase

Ver [`../06-decisiones/registro-adr.md`](../06-decisiones/registro-adr.md).
