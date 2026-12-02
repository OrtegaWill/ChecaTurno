# SPEC-06 · Reglas de asistencia, incidencias y correcciones

**Estado:** Propuesto · **Fases:** 5 (registro y cálculo) y 6 (revisión y correcciones) · **Depende de:** SPEC-03

Esta especificación es la fuente única de las reglas de negocio de asistencia. Los valores marcados con ⚑ son **propuestas pendientes de confirmación** (ver [decisiones pendientes](../06-decisiones/decisiones-pendientes.md)); son parámetros de configuración, no constantes en el código.

## 1. Eventos y secuencia

| Modo | Eventos | Secuencia válida |
|---|---|---|
| **Inicial** (`meal_break_enabled = 0`) | `ENTRY`, `EXIT` | ENTRY → EXIT → (nueva jornada) ENTRY… |
| **Futuro** (`meal_break_enabled = 1`) | `ENTRY`, `MEAL_START`, `MEAL_END`, `EXIT` | ENTRY → MEAL_START → MEAL_END → EXIT; también se permite ENTRY → EXIT directo si no se registró la comida (ADR-011) |

- **RN-ASI-01** El **siguiente evento permitido** de un empleado depende solo de su último evento *efectivo* (sin anular). Sin jornada abierta → solo `ENTRY`. Con jornada abierta → el siguiente de la secuencia.
- **RN-ASI-02** La hora del evento es siempre la del servidor (`recorded_at`, UTC). La **fecha laboral** (`local_work_date`) es la fecha local de la `ENTRY` que abrió la jornada; una `EXIT` hereda la fecha laboral de su jornada abierta, aun cruzando la medianoche.
- **RN-ASI-03** Una checada se rechaza sin efectos si no corresponde al siguiente evento (sin entrada previa, doble entrada, doble salida).
- **RN-ASI-04** ⚑ **Intervalo mínimo** entre dos checadas del mismo empleado: 5 minutos, para evitar toques accidentales. Se configura en Administración.
- **RN-ASI-05** ⚑ **Jornada abierta máxima:** 16 horas. Si una `ENTRY` lleva más de ese tiempo sin `EXIT`, el cierre automático la marca con la incidencia `MISSING_PUNCH` ("falta salida") y `OPEN_SHIFT_CLOSED`; la jornada **no** se cuenta como horas trabajadas hasta que alguien la corrija; el empleado puede abrir una nueva jornada con una `ENTRY`.
- **RN-ASI-06** Una checada nunca se edita ni se borra; ver correcciones (§7).
- **RN-ASI-07** Un día laboral puede tener más de una jornada (salió a un trámite y regresó): las secuencias ENTRY/EXIT se repiten y las horas se suman. El retardo se evalúa solo con la primera `ENTRY` del día.

## 2. Horario vigente

- **RN-ASI-08** El horario de un día es el de la asignación del empleado vigente en la `local_work_date`, con la fila del día de la semana (`iso_weekday`). Sin fila para ese día, es **día de descanso**.
- **RN-ASI-09** Sin asignación vigente, no hay evaluación (ver RF-HOR-04).

## 3. Cálculos

**Entrada esperada** = `start_time` del día; **salida esperada** = `end_time` (si es menor, del día siguiente).

| Concepto | Regla |
|---|---|
| **Retardo** | Primera `ENTRY` efectiva del día cuya hora local, **truncada al minuto**, es **mayor que** entrada esperada + tolerancia. ⚑ Tolerancia por defecto: 10 min. Hasta el minuto de la tolerancia inclusive no es retardo. |
| **Minutos de retardo** | Diferencia entre la `ENTRY` y la entrada esperada (no solo el exceso sobre la tolerancia). |
| **Salida anticipada** | `EXIT` efectiva anterior a la salida esperada. ⚑ Sin tolerancia propia por defecto (0). Genera `EARLY_EXIT` solo informativa para revisión. |
| **Falta** | Día laboral del horario, no festivo, sin vacaciones ni permiso aprobado que lo cubran y **sin ninguna `ENTRY` efectiva** al cerrar el día. |
| **Checada omitida** | Jornada con `ENTRY` sin `EXIT` al cerrar el día, o `EXIT` sin `ENTRY` por corrección. |
| **Horas trabajadas** | Suma de (`EXIT` − `ENTRY`) de cada jornada completa y efectiva; en modo comida se resta (`MEAL_END` − `MEAL_START`). Se presenta en horas y minutos. |
| **Horas programadas** | Suma de las horas del horario de los días laborales evaluados. |
| **Diferencia** | Trabajadas − programadas, **solo informativa**. No existe "hora extra": no se acumula, autoriza ni paga como tal. |
| **Días festivo / descanso trabajados** | Si hay checada en festivo o en día de descanso, se marca `HOLIDAY_WORKED` / `REST_DAY_WORKED` para revisión de prenómina. |

- **RN-ASI-10** ⚑ Los retardos **no** se convierten automáticamente en falta (la política es decisión del negocio; se reporta el conteo).
- **RN-ASI-11** Vacaciones o permisos **aprobados** cubren el día (o el tramo del permiso): no generan falta; un día de vacaciones no cuenta como falta ni como retardo.
- **RN-ASI-12** Un permiso aprobado por horas justifica automáticamente un retardo o salida anticipada dentro de su rango (la incidencia se crea ya `JUSTIFIED`).
- **RN-ASI-13** Todas las comparaciones de horario se hacen en la zona horaria de la empresa; los instantes se guardan en UTC.

## 4. Evaluación diaria (cierre)

Tarea programada (`schedule:run` por cron cada minuto) que evalúa cada día laboral **después de que termina la jornada esperada más una gracia**: ⚑ 60 minutos tras la salida esperada; para el cierre de ausencias de todos se corre además a las 02:00 hora local.

- **RF-ASI-01** Es **idempotente**: ejecutarla dos veces no duplica incidencias (clave única).
- **RF-ASI-02** Genera `LATE`, `ABSENCE`, `MISSING_PUNCH`, `EARLY_EXIT`, `OPEN_SHIFT_CLOSED`, `HOLIDAY_WORKED`, `REST_DAY_WORKED`, con `source = SYSTEM`, estado `OPEN`, salvo que una vacación o permiso las justifique.
- **RF-ASI-03** Si se aprueba después una vacación o permiso que cubre una falta ya generada, la incidencia pasa a `JUSTIFIED` automáticamente, con referencia a la solicitud.
- **RF-ASI-04** Si hubo una corrección aprobada, el cálculo se rehace para ese día y las incidencias se actualizan sin perder historial (la incidencia anterior queda `CLOSED` con nota).
- **RF-ASI-05** Si la tarea no corrió (cron caído), al reanudarse recupera los días pendientes (hasta 14 días atrás) y avisa en el dashboard.

## 5. Incidencias

| Estado | Significado |
|---|---|
| `OPEN` | Detectada, pendiente de revisión |
| `JUSTIFIED` | Aceptada una justificación (motivo y quién) |
| `REJECTED` | La justificación se rechazó; la incidencia permanece como injustificada |
| `CLOSED` | Superada por una corrección o permiso |

- **RF-INC-01** Supervisores (su equipo) y administrador justifican o rechazan con comentario obligatorio. Un supervisor no revisa las propias (RN-ROL-02).
- **RF-INC-02** Una **falta** puede justificarse como: vacaciones, permiso, incapacidad (nota con folio, sin adjuntos en la v1), otro. El motivo queda en la incidencia.
- **RF-INC-03** Incidencias **manuales** (`source = MANUAL`) por supervisor o administrador con descripción.
- **RF-INC-04** Bandeja de pendientes con filtros por empleado, tipo, estado y fechas; el empleado ve las suyas y puede ver la justificación.

## 6. Reglas sobre el registro de comida

Preparado, deshabilitado. Cuando se active (SPEC-03 §6.1): cuatro eventos en orden; la comida se descuenta del tiempo trabajado; la salida a comida sin regreso se trata como `MISSING_PUNCH`. ⚑ Se confirma la política de comida pagada o no antes de activarlo.

## 7. Correcciones auditables

**Principio:** la checada original jamás se modifica ni se borra. Una corrección es un movimiento nuevo.

| Tipo | Cuándo | Efecto |
|---|---|---|
| `ANNOTATION` | Aclarar una checada | Nota sin cambiar el cálculo |
| `VOID` | Checada hecha por error | La checada deja de ser *efectiva* (sigue visible, tachada) |
| `REPLACEMENT` | Hora o tipo erróneo | Anula la original y crea otra checada con `source = ADMIN_CORRECTION` |
| `MANUAL_ENTRY` | Checada omitida o contingencia | Crea checada `ADMIN_CORRECTION` sin original |

- **RN-COR-01** Motivo obligatorio (mínimo 10 caracteres).
- **RN-COR-02** ⚑ El supervisor **propone** y el administrador **aprueba**; las del administrador se aprueban en el mismo acto, con aviso en auditoría. Nadie aprueba su propia corrección salvo el administrador (que es único aprobador).
- **RN-COR-03** Una corrección no puede dejar una secuencia inválida; se valida al proponerla y al aprobarla.
- **RN-COR-04** Las correcciones pendientes no alteran los reportes; las aprobadas sí y marcan el día como "corregido".
- **RN-COR-05** Consulta de historial: el reporte puede mostrar original, corrección, autor, aprobador y motivo.
- **RN-COR-06** Las correcciones de periodos ya exportados como prenómina se permiten, pero el sistema avisa "este periodo ya fue exportado".

## 8. Hora del servidor

- **RN-TIE-01** Un trabajo diario compara la hora del servidor con la cabecera `Date` de una fuente externa de confianza; ⚑ con desviación mayor a 60 s genera `security_events` tipo `CLOCK_DRIFT` y una alerta en el dashboard. Si el hosting bloquea salidas externas, se omite y se documenta.
- **RN-TIE-02** México suprimió el horario de verano en 2022 (salvo municipios fronterizos); `America/Mexico_City` no tiene cambio de hora. La zona es configurable por si Bella Qeen está en zona distinta (D-5).

## 9. Semana

Semana de **lunes a domingo** (ISO 8601). El número de semana mostrado en el reloj y en reportes es el ISO. ⚑

## 10. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-ASI-01 | Horario 09:00–18:00, tolerancia 10: entrada 09:10:00 → sin retardo; 09:10:59 → sin retardo (se compara a minuto completo, hora truncada al minuto); 09:11 → retardo de 11 min. |
| CA-ASI-02 | Día laboral sin ninguna checada, sin festivo ni solicitud → incidencia `ABSENCE` abierta tras el cierre. |
| CA-ASI-03 | El mismo día con vacaciones aprobadas → no hay falta. |
| CA-ASI-04 | Entrada sin salida al cerrar el día → `MISSING_PUNCH` abierta; horas trabajadas = 0 para esa jornada hasta corregir. |
| CA-ASI-05 | Entrada 22:00 y salida 06:00 del día siguiente → una jornada de 8 h con `local_work_date` del día de entrada. |
| CA-ASI-06 | El cierre diario ejecutado dos veces → exactamente una incidencia por empleado, día y tipo. |
| CA-ASI-07 | Una corrección `VOID` aprobada → la checada deja de contar, sigue visible y queda en auditoría con autor y motivo. |
| CA-ASI-08 | Una checada en festivo → ninguna falta ni retardo y marca `HOLIDAY_WORKED`. |
| CA-ASI-09 | Salida a las 19:30 con horario hasta 18:00 → horas trabajadas incluyen el tiempo y **no** se genera ningún concepto de horas extra. |
| CA-ASI-10 | Un permiso aprobado 10:00–12:00 cubre un retardo de 10:30 → la incidencia nace `JUSTIFIED`. |
| CA-ASI-11 | Intentar `UPDATE` o `DELETE` de una checada desde la aplicación → falla. |
