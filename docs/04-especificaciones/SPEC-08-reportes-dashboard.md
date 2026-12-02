# SPEC-08 · Reportes, exportaciones y dashboard

**Estado:** Propuesto · **Fases:** 2 (dashboard base) y 7 (reportes) · **Depende de:** SPEC-06, SPEC-07

## 1. Dashboard administrativo (Fase 2, con datos reales desde la Fase 5)

Tarjetas del día (hora local de la empresa): **presentes** (con jornada abierta o cerrada hoy), **ausentes aún** (esperados y sin entrada), **retardos de hoy**, **solicitudes pendientes** (vacaciones y permisos), **incidencias abiertas**, **equipos activos** y **alertas** (equipos no autorizados rechazados, desviación de reloj, tarea de cierre atrasada, empleados sin horario, jornadas abiertas antiguas).
En la Fase 2 el dashboard se construye con la estructura y datos de ejemplo/ceros; las consultas reales se enchufan en las Fases 3 a 6.

- **RF-DASH-01** Solo `dashboard.admin`. Cada tarjeta enlaza al detalle filtrado.
- **RF-DASH-02** Consultas eficientes (agregados indexados); el dashboard carga en < 1 s con 10 empleados.
- **RF-DASH-03** Panel de supervisor: lo mismo restringido a su equipo.

## 2. Reportes

El periodo principal es **semanal (lunes a domingo)**, con rango libre opcional. Todos los reportes aceptan filtros: empleado, departamento, supervisor, fechas y estatus.

| Reporte | Contenido | Roles |
|---|---|---|
| **Asistencia semanal por empleado** | Por día: entrada, salida, horas trabajadas, programadas, marca de retardo/falta/omisión/corregido/vacaciones/permiso/festivo | Admin, Supervisor (equipo) |
| **Entradas y salidas** | Detalle de checadas, con origen (equipo, corrección) | Admin, Supervisor (equipo) |
| **Retardos** | Fecha, empleado, minutos, justificado o no | Admin, Supervisor (equipo) |
| **Faltas** | Justificadas e injustificadas | Admin, Supervisor (equipo) |
| **Incidencias** | Abiertas, justificadas, rechazadas | Admin, Supervisor (equipo) |
| **Vacaciones y permisos** | Solicitudes, estado, saldo | Admin, Supervisor (equipo) |
| **Resumen general** | Totales de la semana por empleado | Admin, Supervisor (equipo) |
| **Prenómina (resumen semanal)** | Por empleado: días laborados, horas trabajadas y programadas, retardos, faltas justificadas e injustificadas, vacaciones, permisos (con/sin goce), festivos y descansos trabajados | Solo Admin |
| **Mis registros** | Asistencia propia | Empleado |

- **RN-REP-01** Los reportes se calculan desde checadas efectivas, horarios, incidencias, solicitudes y correcciones aprobadas; no hay tabla de reportes.
- **RN-REP-02** El reporte nunca oculta una corrección: muestra el marcador "corregido" y el detalle.
- **RN-REP-03** **No** existen columnas de horas extra, dobles ni triples. La prenómina incluye la **diferencia** horas trabajadas − programadas como dato informativo y las marcas de festivo/descanso trabajados para que quien calcula la nómina decida.
- **RN-REP-04** Los reportes con datos de empleados exigen el permiso correspondiente; toda exportación queda en auditoría (quién, qué filtros, cuándo) (LFPDPPP).
- **RN-REP-05** Los importes de tiempo se muestran en `HH:MM`; las fechas en `dd/mm/aaaa`; los nombres de empleado completos.
- **RN-REP-06** Si hay incidencias `OPEN` en el periodo, la prenómina muestra el aviso "hay N incidencias sin revisar" y no impide exportar.

## 3. Exportaciones

- **RF-EXP-01** Excel `.xlsx` (`maatwebsite/excel`) y PDF (`dompdf`). Un archivo por reporte.
- **RF-EXP-02** Encabezado con nombre de la empresa, periodo, fecha y hora de generación (hora local) y quién la generó.
- **RF-EXP-03** Exportaciones grandes se procesan por bloques; en hosting compartido el límite práctico es ≈ 10 empleados × 1 mes sin problema; si supera tiempo o memoria, se divide por semanas.
- **RF-EXP-04** Los archivos no se guardan en un directorio público; se generan y se entregan al usuario autenticado.
- **RNF-EXP-01** Protección contra inyección de fórmulas en Excel: los textos que comienzan con `=`, `+`, `-`, `@` se prefijan con apóstrofo.

## 4. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-REP-01 | Dada una semana con una corrección aprobada, cuando se genera el reporte, entonces se ve la hora corregida con el marcador y el original consultable. |
| CA-REP-02 | Un supervisor no puede obtener datos de empleados de otro supervisor, ni por filtros ni manipulando la URL. |
| CA-REP-03 | El Excel exportado coincide, fila por fila, con la pantalla del reporte. |
| CA-REP-04 | Cada exportación genera una entrada de auditoría. |
| CA-REP-05 | Ningún reporte contiene la palabra ni columna de horas extra. |
| CA-REP-06 | Un empleado con nombre que empieza con `=` aparece como texto en el Excel y no se ejecuta como fórmula. |
| CA-DASH-01 | Cuando un empleado checa entrada tarde, el dashboard actualiza presentes y retardos al recargar. |
