# Pruebas finales: roles, seguridad y rendimiento

**Estado:** Resultados de la Fase 8 · **Alcance:** lo verificable sin el servidor real. Lo que requiere hosting, datos reales o personas está en §5 como pendiente.

## 1. Roles (CA-ROL-06)

`tests/Feature/Security/RoleSweepTest.php` recorre **todas** las rutas del sistema, no una muestra:

| Prueba | Qué garantiza |
|---|---|
| Cada ruta exige exactamente el permiso asignado | La tabla `EXPECTED_ROUTE_PERMISSIONS` está escrita a mano; si alguien cambia o quita un `can:` el CI falla. Se comprobó cambiando el permiso de Auditoría: la prueba lo detecta |
| Toda ruta autenticada declara un permiso | Solo `/` (inicio) y `POST /salir` quedan sin permiso, a propósito |
| Todo permiso usado existe en la matriz de SPEC-01 | No hay permisos huérfanos ni inventados |
| Ruta por ruta, supervisor y empleado reciben 403 donde la matriz lo niega | Se prueba con cada método HTTP, sin depender de que exista el registro |
| Un invitado es enviado a `/entrar` en toda ruta autenticada | Ninguna ruta protegida responde sin sesión |
| Las rutas públicas son exactamente las esperadas | Una ruta pública nueva hace fallar la prueba y obliga a revisarla |
| El reloj rechaza un navegador sin equipo autorizado | SPEC-04 |
| Ninguna ruta del reloj acepta hora enviada por el navegador | CLAUDE.md |

Complementan a `PermissionMatrixTest` (matriz permiso × rol), `RouteAccessTest`, `TeamScopeTest` (alcance del supervisor) y `ReportTest` (la prenómina es solo del administrador, un supervisor no ve a empleados ajenos por filtro ni por URL).

## 2. Seguridad (revisión con la skill `security-audit`)

Revisión estática del código y de la configuración más pruebas automáticas. **No es una prueba de penetración** ni sustituye una; si Bella Qeen la requiere, debe contratarse aparte.

| Área (OWASP 2021) | Resultado |
|---|---|
| A01 Control de acceso | Matriz completa verificada (§1). Alcance por equipo en consultas (`scopeVisibleTo`) y Policies |
| A02 Criptografía | Contraseñas y NIP con hash (bcrypt, 12 rondas); credencial de equipo almacenada como hash; HTTPS exigido por `checaturno:preflight`; cookie `Secure`, `HttpOnly`, `SameSite=Lax` |
| A03 Inyección | Sin consultas con entrada de usuario sin parámetros (los `whereRaw`/`selectRaw` son constantes); salida Blade escapada (los dos `{!! !!}` renderizan insignias fijas); exportaciones neutralizan fórmulas (CA-REP-06) |
| A04 Diseño inseguro | Checada inmutable; hora solo del servidor; transacción con bloqueo (ADR-008, ADR-010) |
| A05 Configuración | Cabeceras CSP, HSTS, `X-Frame-Options`, `nosniff`, `Referrer-Policy`; página de error sin detalles (identificador de incidente); `APP_DEBUG` exigido en `false` por el preflight |
| A06 Componentes vulnerables | `composer audit` y `npm audit --omit=dev`: **0 hallazgos** (también se ejecuta en CI) |
| A07 Autenticación | Límite de intentos de inicio de sesión, bloqueo de NIP, cambio de NIP obligatorio, sesión invalidada al cambiar contraseña |
| A08 Integridad | Sin deserialización de entrada; migraciones versionadas |
| A09 Registro y monitoreo | Auditoría y eventos de seguridad; sin credenciales en logs ni interfaz (pruebas de la Fase 4); alertas del panel para hora, cron, respaldo y equipos |
| A10 SSRF | Única salida HTTP: `clock:check-drift` hacia una URL fija de configuración |

**Hallazgos y acciones**

| # | Hallazgo | Severidad | Acción |
|---|---|---|---|
| S-1 | `trustProxies('*')` permite falsificar `X-Forwarded-For` si el sitio es alcanzable sin pasar por el proxy del hosting; afectaría IP de auditoría y límites por IP | Baja/media | Hecho: configurable con `TRUSTED_PROXIES` (por defecto `*`, igual que antes). Pendiente: fijar las IP reales cuando Hostinger las confirme (H12) |
| S-2 | 13 modelos usan `$guarded = []` | Informativa | Ningún controlador pasa `request()->all()`; cada acción arma sus atributos. Mantener la regla en revisiones |
| S-3 | Sin segundo factor para administradores | Media | Ya propuesto para v1.1 (D-6) |
| S-4 | Los respaldos contienen datos personales y quedan en el servidor | Media | Permisos 600, carpeta privada, copia cifrada fuera del servidor ([respaldos](respaldos-y-restauracion.md)); sin descarga por web a propósito (ADR-014) |
| S-5 | La cookie del equipo no se cifra con `APP_KEY` (ADR) | Aceptada | Es un valor aleatorio de 256 bits; en BD solo hay su hash, así que rotar la clave no revoca equipos y la BD no permite reconstruirla |

## 3. Rendimiento

`tests/Feature/Reports/ReportPerformanceTest.php` (SQLite en memoria; el CI lo repite en MySQL):

| Prueba | Resultado |
|---|---|
| Consultas de la prenómina con 5 y con 40 empleados | 14 y 12: **no crecen con la plantilla** (no hay N+1) |
| Consultas del panel del administrador con 5 y con 40 empleados | No crecen (±2) |
| Prenómina de 100 empleados con una semana de checadas (1 000 filas) | Muy por debajo de 5 s (umbral de la prueba); RF-DASH-02 pide < 1 s con 10 empleados |

Bella Qeen opera con decenas de empleados, así que el margen es amplio. **Falta medir en el hosting real** (CPU compartida, MySQL remoto): ver §5.

## 4. Suite completa y calidad

- Pest: toda la suite verde en SQLite local y, para MySQL, en el CI del PR (servicio `mysql:8.0`).
- Pint y Larastan (nivel 6) sin errores. `composer audit` sin hallazgos.

## 5. Pendiente (no automatizable aquí)

| # | Pendiente | Quién | Bloquea la puesta en marcha |
|---|---|---|---|
| T-1 | Confirmar el plan de Hostinger y la lista H1 a H12 (D-1) | Will | Sí |
| T-2 | Despliegue real y `checaturno:preflight` sin fallas | Will / quien despliega | Sí |
| T-3 | **Prueba de restauración** con un respaldo real y registro en la bitácora | Administrador | Sí |
| T-4 | Medición de tiempos en el hosting (prenómina, dashboard) | Quien despliega | No |
| T-5 | Prueba manual con datos reales de Bella Qeen (una semana en paralelo con el método actual) | Bella Qeen | Recomendado |
| T-6 | ~~Prueba de extremo a extremo con Playwright~~ **Hecha**: `e2e/` (reloj, vacaciones, corrección, exportación) y job `e2e` del CI. Ver §6 | Desarrollo | No |
| T-7 | Capacitación (plan en el [manual](manual-administrador.md#8-capacitación-sugerida-90-min)) | Administrador | Sí |
| T-8 | Validación legal del [aviso de privacidad](aviso-privacidad-borrador.md) y su publicación (D-8) | Asesoría legal | Sí |
| T-9 | Revisión legal de reglas laborales; **horas extra y tope semanal siguen sin implementarse** hasta que Will confirme las reglas (ADR-006) | Will / asesoría | No |

## 6. Pruebas de extremo a extremo (Playwright)

- Ubicación: `e2e/` y `playwright.config.ts`. Se corren con `npm run e2e` (la primera vez, `npm run e2e:install` y `npm run build`).
- Cubren, por la interfaz real: activación de un equipo y checada con NIP (`clock.spec.ts`), solicitud y aprobación de vacaciones (`requests.spec.ts`), propuesta y aprobación de una corrección (`corrections.spec.ts`) y exportación a Excel con su rastro de auditoría (`reports.spec.ts`).
- Datos: `E2eSeeder` (solo con `APP_ENV=e2e`) crea un administrador, un supervisor y un empleado de prueba. `global-setup.ts` reinicia la base en cada corrida y **se niega** a hacerlo si la base no contiene «test» o «e2e» en su nombre; en local usa `database/e2e.sqlite`.
- CI: job `e2e` aparte del de Pest, con MySQL 8, un solo proceso, sin reintentos y reporte/trazas solo cuando falla.
- Las pruebas no dependen de la hora del día ni de fechas fijas (fechas relativas a hoy, en `America/Mexico_City`).
