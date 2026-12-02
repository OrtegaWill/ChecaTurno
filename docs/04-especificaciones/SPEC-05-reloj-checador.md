# SPEC-05 · Reloj checador

**Estado:** Propuesto · **Fase:** 5 · **Depende de:** SPEC-03, SPEC-04, SPEC-06
**Referencia visual vigente:** [`referencias/reloj-checador-mockup-vigente.png`](../referencias/reloj-checador-mockup-vigente.png). El otro mockup (con UUID visible) queda **descartado** porque exponía un identificador del equipo (ver ADR-007).

## 1. Qué es

La pantalla pública que usan los empleados en una computadora autorizada para registrar su entrada y su salida. No tiene menú ni acceso a información administrativa o reportes. Su propósito es una sola tarea hecha en menos de 10 segundos.

## 2. Pantalla

Estructura del mockup vigente:

- **Encabezado:** marca *ChecaTurno* · **nombre de la empresa** (configurable) · subtítulo "Sistema de Control de Asistencia"; **ubicación** (configurable) con la leyenda "Hora del servidor"; fecha larga (por ejemplo "Jueves, 24 de abril de 2025") y **número de semana ISO**.
- **Reloj grande** `HH:MM:SS` con la leyenda "Hora del servidor · México".
- **Formulario:** *Número de empleado*, *NIP personal* (enmascarado, con botón de ojo para ver mientras se mantiene pulsado), botones **Registrar entrada** (verde) y **Registrar salida** (naranja/rojo).
- **Estado de asistencia:** cuadro que inicia con "Esperando identificación del empleado…" y muestra el resultado.
- **Instrucciones** en el panel derecho (4 pasos del mockup) y la leyenda "Tu información está protegida".
- **Sin UUID, sin credenciales, sin datos de otros empleados.** Opcionalmente una insignia discreta "Equipo autorizado" sin identificadores.
- Si se habilita el registro de comida (futuro), los botones pasan a ser cuatro: *Entrada*, *Salida a comida*, *Regreso de comida*, *Salida*, mostrando solo los coherentes con el estado.

## 3. Flujo del empleado

1. Escribe su número de empleado (el campo tiene el foco al cargar la pantalla).
2. Escribe su NIP (teclado numérico en pantalla opcional para equipos táctiles).
3. Pulsa **Registrar entrada** o **Registrar salida**.
4. Ve la confirmación durante 5 segundos y la pantalla se limpia sola.

Decisión de diseño: se mantienen **dos botones explícitos** como en el mockup, y el servidor valida que el evento pedido sea el que corresponde. Si no corresponde, **no registra nada** y explica por qué.

## 4. Requisitos funcionales

| ID | Requisito |
|---|---|
| RF-CHK-01 | La pantalla solo carga si la computadora está autorizada (SPEC-04); si no, muestra "Equipo no autorizado. Pide a un administrador que lo active" y el enlace a activación. |
| RF-CHK-02 | La hora mostrada proviene del servidor: al cargar se pide `GET /checador/hora` (devuelve el instante UTC y la zona), el reloj avanza con el contador monotónico del navegador y se resincroniza cada 5 minutos. Cambiar el reloj de Windows no altera nada. |
| RF-CHK-03 | Nombre de empresa, ubicación, fecha y semana se obtienen de la configuración y reflejan los cambios del administrador (≤ 5 min con la pantalla abierta). |
| RF-CHK-04 | `POST /checador/registrar` recibe número, NIP, evento solicitado y `request_id`. **Nunca** acepta una hora. |
| RF-CHK-05 | El backend valida en este orden: equipo autorizado → límite de intentos → empleado activo y NIP correcto → secuencia/intervalo → registro. |
| RF-CHK-06 | El registro ocurre dentro de una transacción con bloqueo de la fila del empleado; dos solicitudes simultáneas del mismo empleado generan como máximo una checada válida. |
| RF-CHK-07 | Éxito: muestra el primer nombre del empleado, el tipo de evento y la hora local; ejemplo "Ana · Entrada registrada 09:02". Verde. Tras 5 s se limpian los campos. |
| RF-CHK-08 | Mensaje de entrada tardía (informativo, no sanciona): "Entrada registrada 09:25 (retardo)". El empleado ve que es retardo para evitar sorpresas, pero no se le abre nada para disputar en el kiosco. |
| RF-CHK-09 | Errores **genéricos para credenciales**: "Número de empleado o NIP incorrecto" sin distinguir cuál falló. |
| RF-CHK-10 | Errores específicos solo tras autenticar: "Ya registraste tu entrada hoy a las 09:02. Si vas a salir, usa Registrar salida" / "No tienes entrada registrada" / "Espera un momento antes de volver a checar". |
| RF-CHK-11 | Doble toque: el `request_id` (UUID generado al cargar/limpiar el formulario) garantiza idempotencia; reenviar el mismo no duplica y devuelve el resultado original. |
| RF-CHK-12 | Los botones se deshabilitan mientras se envía; hay tiempo máximo de 10 s con mensaje de reintento. |
| RF-CHK-13 | Si el empleado debe cambiar su NIP (`nip_must_change`), tras validarlo se le pide uno nuevo antes de registrar. |
| RF-CHK-14 | Inactividad: si pasan 30 s con datos escritos y sin enviar, la pantalla se limpia. |
| RF-CHK-15 | La pantalla es adaptable (RWD) y legible a 1 m: reloj ≥ 72 px, botones ≥ 64 px de alto, contraste AA. |
| RF-CHK-16 | El checador no usa cookies de sesión de usuario, solo la cookie de dispositivo, y no permite navegar a otras secciones. |
| RF-CHK-17 | Si el servidor detecta una desviación de reloj mayor a 60 s frente a la referencia diaria (SPEC-06 §8), muestra una alerta administrativa (no al empleado). |

## 5. Seguridad de la pantalla

- **RNF-CHK-01** Límite de intentos: 5 fallos de NIP por empleado en una ventana → bloqueo de 5 min (SPEC-03); además, **limitación por equipo y por IP**: 10 intentos fallidos por minuto. Los empleados inexistentes cuentan contra el equipo, no contra una persona, para evitar enumeración y bloqueos dirigidos.
- **RNF-CHK-02** Mensajes y tiempos de respuesta similares para número inexistente y NIP erróneo (comparación con hash ficticio).
- **RNF-CHK-03** El NIP viaja por HTTPS en el cuerpo `POST`, nunca en URL; el campo usa `autocomplete="off"`, `inputmode="numeric"`, no se guarda en el navegador ni se registra en logs.
- **RNF-CHK-04** CSRF protegido (token por formulario); respuesta con `Cache-Control: no-store`.
- **RNF-CHK-05** Cabeceras anti-incrustación (`frame-ancestors 'none'`).
- **RNF-CHK-06** Cada checada guarda `device_id`, IP, agente y fuente `KIOSK`.

## 6. Contingencias

| Situación | Procedimiento |
|---|---|
| Sin internet o servidor caído | No se checa en el sistema. Se anota en una hoja física; el administrador captura después una **checada manual (`MANUAL_ENTRY`)** con motivo "Contingencia" (SPEC-06). No se implementa modo sin conexión porque contradice la hora del servidor. |
| Empleado olvidó su NIP | El administrador lo restablece (SPEC-03). |
| Empleado bloqueado | Espera 5 min o lo desbloquea el administrador. |
| Equipo comprometido o robado | Revocar el equipo (SPEC-04). |

## 7. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-CHK-01 | Dado un empleado sin entrada hoy, cuando registra entrada con número y NIP válidos, entonces se crea una checada `ENTRY` con la hora del servidor. |
| CA-CHK-02 | Dado un empleado con entrada abierta, cuando pulsa *Registrar salida*, entonces se crea `EXIT`. |
| CA-CHK-03 | Dado un empleado con entrada abierta, cuando pulsa otra vez *Registrar entrada*, entonces no se crea nada y ve el mensaje explicativo. |
| CA-CHK-04 | Dado un empleado sin entrada, cuando pulsa *Registrar salida*, entonces no se crea nada. |
| CA-CHK-05 | Dado el reloj de Windows adelantado una hora, cuando se checa, entonces `recorded_at` coincide con la hora del servidor. |
| CA-CHK-06 | Dado un equipo no autorizado o revocado, cuando se envía la checada, entonces no se registra (CA-DEV-02, CA-DEV-03). |
| CA-CHK-07 | Cuando se envían simultáneamente dos solicitudes de entrada del mismo empleado desde dos equipos, entonces existe exactamente una checada `ENTRY`. |
| CA-CHK-08 | Cuando se reenvía el mismo `request_id`, entonces no se duplica la checada. |
| CA-CHK-09 | Cuando hay 5 NIP erróneos seguidos, entonces el sexto intento, aun con NIP correcto, se rechaza durante el bloqueo. |
| CA-CHK-10 | Cuando se registra con éxito, entonces tras 5 s los campos quedan vacíos. |
| CA-CHK-11 | Cuando el administrador cambia el nombre de la empresa, entonces el reloj lo muestra en ≤ 5 min. |
| CA-CHK-12 | Un empleado con `TERMINATED` no puede checar y recibe el mensaje genérico. |
| CA-CHK-13 | Una checada desde la pantalla nunca contiene la hora enviada por el navegador (prueba: se envía una hora falsa y se ignora). |

## 8. Notas de implementación (Fase 5)

- Rutas: `GET /reloj/hora`, `POST /reloj/registrar` (junto a `/reloj`, no `/checador/*`).
- Con el NIP pendiente de cambio, el servidor responde 409 `nip_change_required`; el reloj pide el NIP nuevo y reenvía con el mismo `request_id`.
- Los errores de credenciales son un solo mensaje, también para empleado dado de baja o bloqueado (sin distinguir). Incluye la sugerencia de esperar o pedir desbloqueo.
- Con comida habilitada la secuencia es ENTRY → MEAL_START → MEAL_END → EXIT, pero **se permite la salida directa** (ENTRY → EXIT) si no se registró la comida (decisión de Fase 6, ADR-011). Una salida a comida sin regreso sigue siendo `MISSING_PUNCH`; la política de comida pagada o no se define antes de activarla (SPEC-06 §6).
- Una jornada abierta más allá del máximo (16 h) ya no admite salida: solo una entrada nueva; el cierre diario la marca como omitida.
- El estado de la pantalla tras un éxito es verde, o amarillo cuando es retardo.
