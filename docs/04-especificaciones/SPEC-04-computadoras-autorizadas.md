# SPEC-04 · Computadoras autorizadas

**Estado:** Implementado en la Fase 4 (ver §8) · **Fase:** 4 · **Fase crítica de seguridad** · **Depende de:** SPEC-01, SPEC-02

## 1. Objetivo y alcance

Controlar **qué computadoras pueden registrar asistencia**. Resuelve la contradicción del material original: `FUNCIONAMIENTO.MD` hablaba de una sola PC; la hoja de ruta exige **varias PC simultáneas** con códigos de activación, desactivación, revocación y reautorización. Se adopta el modelo de varias PC (ADR-007). No hay asociación empleado ↔ computadora: cualquier empleado puede checar en cualquier equipo autorizado.

**Límite honesto de la tecnología:** un navegador no puede demostrar la identidad física de una computadora. Lo que se garantiza es que *solo un navegador que posea una credencial secreta, activada por un administrador y vigente* puede registrar asistencia. Quien copie el perfil completo del navegador a otro equipo podría usar la credencial hasta que se revoque; las mitigaciones están en la sección 5.

## 2. Modelo de credencial

| Elemento | Naturaleza | Dónde vive | ¿Secreto? |
|---|---|---|---|
| `device_uuid` | Identificador interno del equipo | BD; **no se muestra** en la interfaz | No es credencial; no autentica |
| Código de activación | 8 caracteres de un alfabeto sin ambigüedad (sin 0/O/1/I), un solo uso, vigencia 15 min | Se muestra **una vez** al administrador al crearlo; en BD solo su SHA-256 | Sí, de vida corta |
| Token de dispositivo | 32 bytes aleatorios (`random_bytes`), codificados en base64url | Cookie del navegador autorizado; en BD solo `SHA-256` en `token_hash` | **Sí, la credencial** |

- El token es de alta entropía, por eso basta SHA-256 (rápido y buscable por índice único) y no un hash lento.
- La comparación se hace buscando por `token_hash` y con `hash_equals`.
- El token **nunca** se muestra en la interfaz, nunca se escribe en logs ni en auditoría, nunca viaja en la URL ni en el cuerpo de respuestas de listados.

## 3. Flujos

### 3.1 Registrar y activar una computadora

1. El administrador entra a **Computadoras autorizadas → Agregar equipo**, escribe un alias ("Recepción") y pulsa *Generar código*. Se crea un `authorized_devices` en `PENDING` y un código.
2. El sistema muestra el código **una sola vez** con cuenta regresiva de caducidad. No hay forma de volver a verlo (se genera otro).
3. En la computadora destino, abre `https://…/checador/activar`, escribe el código.
4. El servidor valida (hash, no usado, no caducado, equipo en `PENDING`/reautorización) dentro de una transacción, marca el código como usado, genera el token, guarda su hash, pasa el equipo a `ACTIVE` y responde con la cookie.
5. El navegador queda en el reloj checador. El administrador ve el equipo como activo.

Fallos: código inválido, usado o caducado → mensaje genérico ("Código no válido o vencido"). Tras 5 intentos fallidos desde una IP en 10 minutos, bloqueo temporal y evento de seguridad `ACTIVATION_FAILED`.

### 3.2 Cada solicitud del checador

El middleware `EnsureAuthorizedDevice` se ejecuta en **cada** solicitud al checador (vista y registro), sin caché:
cookie → `SHA-256` → `authorized_devices` con `status = ACTIVE` → si no, se rechaza.
Se actualiza `last_used_at`, `last_ip` y resumen del agente (máximo una vez por minuto para no saturar la BD).

### 3.3 Estados

```
PENDING ──activar──► ACTIVE ◄──reactivar── DISABLED
                       │  └──desactivar──────►   │
                       └──revocar──► REVOKED ◄───┘ (revocar)
REVOKED ──reautorizar (código nuevo)──► ACTIVE   (con token NUEVO; el anterior queda inválido)
```

| Acción | Quién | Efecto | Reversible |
|---|---|---|---|
| **Desactivar** | Admin | Pausa temporal (`DISABLED`): el equipo no checa; conserva su credencial | Sí, *Reactivar* (mismo token) |
| **Revocar** | Admin | `REVOKED` con motivo; el equipo deja de checar de inmediato. El `token_hash` se conserva (solo el hash) para poder registrar `REVOKED_DEVICE_USED` si alguien intenta usar esa credencial | Solo con *Reautorizar* |
| **Reautorizar** | Admin | Genera un código nuevo para ese mismo equipo; al activarse emite un token **nuevo** que reemplaza el hash anterior; el anterior nunca vuelve a servir | — |
| **Eliminar** | — | No existe; se conserva el historial | — |

### 3.4 Vista de equipos (administrador)

Tabla con: alias, estado, fecha de activación, último uso, última IP, navegador y sistema resumidos, quién lo creó. **No muestra** UUID, token, hash ni código. Filtros por estado. Detalle con línea de tiempo (creado, activado, desactivado, revocado, intentos recientes rechazados).

## 4. Requisitos

| ID | Requisito |
|---|---|
| RF-DEV-01 | Módulo de administración de dispositivos solo para `devices.manage` |
| RF-DEV-02 | Generación de códigos de activación de un solo uso, caducidad configurable (15 min por defecto), almacenados con hash |
| RF-DEV-03 | Activación desde el navegador de la computadora sin necesidad de iniciar sesión (el código es la autorización) |
| RF-DEV-04 | Varias computadoras activas a la vez, sin límite técnico; sin bloqueo entre ellas |
| RF-DEV-05 | Consulta de equipos activos y de todos los estados |
| RF-DEV-06 | Desactivar y reactivar |
| RF-DEV-07 | Revocar con motivo, efecto inmediato |
| RF-DEV-08 | Reautorizar un equipo revocado con credencial nueva |
| RF-DEV-09 | Registrar todo intento desde equipo no autorizado, desactivado o revocado en `security_events` (tipo, IP, agente, hora; sin credenciales) |
| RF-DEV-10 | Alerta en el dashboard cuando se rechazan ≥ 5 intentos de equipos no autorizados en una hora |
| RNF-DEV-01 | Cookie `__Host-ct_device`: `HttpOnly`, `Secure`, `SameSite=Strict`, `Path=/`, sin atributo `Domain`; caducidad de 400 días renovada en cada uso (límite de los navegadores) |
| RNF-DEV-02 | Revocar surte efecto en la **siguiente** solicitud, sin cachés intermedias ni sesiones que lo retrasen |
| RNF-DEV-03 | La cookie del dispositivo **no** se cifra con la clave de la aplicación ni depende de ella; rotar `APP_KEY` no revoca equipos |
| RNF-DEV-04 | Ninguna credencial (token, hash, UUID, código previo) se expone en HTML, JSON, JavaScript, URL, logs, auditoría ni correos |
| RNF-DEV-05 | Un código de activación no puede reutilizarse ni activar otro equipo |
| RNF-DEV-06 | Opcional: restringir a IP o rangos (`device_ip_restriction_enabled`), apagado por defecto |

## 5. Mitigaciones del riesgo de copia de credencial

1. Revocación inmediata y reautorización con token nuevo (el token copiado muere).
2. Registro de última IP y agente por equipo; el administrador ve cuando un equipo "cambia de IP" de forma anómala (marca de advertencia si la IP sale del rango habitual).
3. Restricción opcional por IP o red del negocio.
4. Recomendación operativa (manual del administrador): equipo dedicado, navegador en modo quiosco, cuenta del sistema operativo sin permisos de administrador, perfil del navegador no sincronizado, no guardar contraseñas.
5. Revisión periódica de equipos activos (recordatorio mensual en el dashboard).
6. Cada checada guarda su `device_id` para investigar a posteriori.

## 6. Criterios de aceptación

Corresponden a los cinco de la Fase 4 más los de seguridad.

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-DEV-01 | Dadas dos PC activadas con códigos distintos, cuando checan empleados distintos al mismo tiempo, entonces ambas registran sin interferirse. |
| CA-DEV-02 | Dado un navegador sin cookie de dispositivo (o con una inventada), cuando abre `/checador` o envía una checada por `curl`, entonces recibe la pantalla/respuesta "Equipo no autorizado", **no se crea ninguna checada** y se registra `UNAUTHORIZED_DEVICE`. |
| CA-DEV-03 | Dada una PC activa, cuando el administrador la revoca, entonces su siguiente solicitud de checada (incluso con la pantalla ya abierta) es rechazada y no se registra nada. |
| CA-DEV-04 | El administrador ve en la lista todos los equipos con su estado y puede desactivar, reactivar, revocar y reautorizar cada uno. |
| CA-DEV-05 | Al inspeccionar el HTML, las respuestas de red, el almacenamiento local y los logs de cualquier pantalla de administración, no aparece ningún token, hash, UUID ni código previo; el código de activación aparece únicamente en el momento de su creación. |
| CA-DEV-06 | Un código usado, caducado o inventado no activa nada; 5 fallos seguidos provocan bloqueo temporal. |
| CA-DEV-07 | Dado un equipo revocado, cuando se reautoriza y activa, entonces el token anterior sigue siendo inválido y el nuevo funciona. |
| CA-DEV-08 | Dada la cookie `__Host-ct_device`, su respuesta incluye `HttpOnly`, `Secure`, `SameSite=Strict`. |
| CA-DEV-09 | Un equipo desactivado no checa y, al reactivarse, vuelve a checar sin repetir la activación. |
| CA-DEV-10 | Cuando un empleado checa, entonces la checada queda ligada a `device_id` y es auditable. |

## 7. Pruebas obligatorias

Pruebas de característica Pest para cada criterio; pruebas de seguridad con la skill `security-audit` y revisión manual de cabeceras de cookie; prueba de concurrencia (dos PC y un mismo empleado) en SPEC-05.

## 8. Notas de implementación (Fase 4)

- La activación vive en `/reloj/activar` (no `/checador/activar`), junto al reloj en `/reloj`. El reloj y su encabezado exigen equipo activo (`EnsureAuthorizedDevice`).
- `device_activation_codes` no incluye `failed_attempts`: el código se busca por hash, así que un código inventado no tiene fila donde contar; el bloqueo es por IP (5 fallos en 10 minutos, `ACTIVATION_FAILED`).
- El middleware deja el equipo en `request()->attributes['authorized_device']` para que la Fase 5 guarde `device_id` en cada checada (**CA-DEV-10 se cierra en la Fase 5**).
- La cookie `__Host-ct_device` queda fuera del cifrado de cookies. Exige HTTPS (en local, `localhost` lo acepta).
- Restricción por IP (RNF-DEV-06) y vigencia del código se editan en Configuración.
- **CA-DEV-10 (Fase 5):** cada checada guarda `device_id`; la ficha del equipo muestra cuántas checadas registró.
- **Cambio anómalo de IP (§5.2, Fase 5):** la red habitual es el /24 (IPv4) o /48 (IPv6) de la primera IP vista tras activar. Si una solicitud llega desde otra red se marca el equipo (`ip_anomaly_at`, evento `DEVICE_IP_ANOMALY`, alerta en el dashboard); el administrador la confirma como habitual o revoca el equipo. No bloquea la checada: solo advierte.
- **Recordatorio mensual (§5.5, Fase 5):** el dashboard avisa cuando pasaron 30 días desde la última revisión (o desde la activación más antigua si nunca hubo). El botón «Marcar revisión realizada» en Computadoras lo registra en auditoría.
