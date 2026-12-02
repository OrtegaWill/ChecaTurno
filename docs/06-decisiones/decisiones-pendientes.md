# Decisiones de negocio pendientes de confirmación

**Estado:** Propuesto. Will autorizó adaptar reglas y resolver con una propuesta; **mientras no diga lo contrario se avanza con el valor recomendado**. Cada decisión es un parámetro configurable o fácil de cambiar, salvo D-1 y D-5 que dependen de datos externos.

| ID | Pregunta | Recomendación (valor por defecto en las specs) | Si se decide distinto |
|---|---|---|---|
| **D-1** | ¿Qué plan de Hostinger hay y ofrece PHP 8.3, SSH, Composer y cron? ¿La base es MySQL 8 o MariaDB? | Laravel **13** con PHP 8.3. Se confirma con la lista H1–H12 de la [arquitectura](../02-arquitectura/arquitectura-inicial.md) antes de iniciar la Fase 2 | Si no hay PHP 8.3, Laravel 12 (soporte hasta 2027) sin cambios de diseño |
| **D-2** | Seguridad del NIP | 6 dígitos, bloqueo de 5 min tras 5 fallos, cambio obligatorio en el primer uso, restablecimiento solo por el administrador | Longitud 4–8 configurable |
| **D-3** | Reglas de retardo y secuencia | Tolerancia 10 min; el retardo **no** se convierte en falta; intervalo mínimo entre checadas 5 min; jornada abierta máxima 16 h | Todo es configuración; "N retardos = falta" se podría añadir como regla posterior |
| **D-4** | Quién autoriza | El supervisor de cada empleado (campo en la ficha) autoriza vacaciones, permisos e incidencias de su equipo; las del supervisor las autoriza el administrador; las **correcciones de checadas las aprueba solo el administrador** (el supervisor las propone); el supervisor exporta reportes de su equipo, no la prenómina de toda la empresa | Dar al supervisor aprobación de correcciones (menos segregación) |
| **D-5** | Ubicación real de Bella Qeen y zona horaria | `America/Mexico_City`, ubicación mostrada "México" hasta que se edite. Si el negocio está en municipio fronterizo u otra zona, se cambia el ajuste `timezone` | Ajuste de configuración, sin código |
| **D-6** | Endurecimiento de equipos y cuentas | Restricción por IP **apagada**; 2FA para administradores **propuesto para v1.1** | Activar IP o 2FA desde la v1 |
| **D-7** | Prenómina con días festivos y descansos trabajados | ChecaTurno **marca** `HOLIDAY_WORKED` / `REST_DAY_WORKED` y el total de horas; **no** calcula pagos adicionales (prima dominical 25 %, pago doble en festivo) porque no se maneja nómina ni horas extra. Registro de comida pagado o no: se define antes de activarlo | Añadir cálculo en una fase posterior |
| **D-8** | Retención de datos y aviso de privacidad | No purgar checadas ni auditoría en la v1; Bella Qeen publica un aviso de privacidad a sus empleados antes de operar (LFPDPPP) y conserva los controles de asistencia durante la relación laboral y después, según indique su asesoría legal | Política de depuración por años |
| **D-9** | "Diseño DWP" en la arquitectura original | Se interpreta como diseño **web adaptable** (*responsive*) | Confirmar o corregir el término |

| **D-10** | Reglas de solicitudes que la spec no precisa (Fase 6) | Una solicitud de vacaciones no abarca dos años (se hacen dos); los días se descuentan del saldo del año de inicio; un permiso puede solicitarse con fechas pasadas (para justificar incidencias) y solo se valida contra traslape con aprobados; el permiso cubre una falta solo si abarca toda la jornada del día; un retardo o salida anticipada se justifican si su hora cae en el rango del permiso; el empleado cancela solo pendientes | Limitar permisos retroactivos a N días; permitir saldos que crucen de año |
| **D-11** | RN-COR-06 («este periodo ya fue exportado») | **Resuelta en la Fase 7:** tabla `payroll_exports`; la corrección se permite y avisa en el mensaje de éxito, en la pantalla del día y en la prenómina | — |
| **D-12** | Criterios de la prenómina (Fase 7) | *Horas programadas* = las del horario en días laborales sin festivos, incluso en días de vacaciones o permiso; *diferencia* = trabajadas − programadas, solo informativa; *permiso sin goce* = tipo `UNPAID`, el resto con goce; una falta pendiente de revisión cuenta como injustificada; los totales excluyen hoy y días futuros; el informe «Entradas y salidas» conserva las checadas anuladas marcadas como tales | Cambiar el criterio es local en `ReportBuilder::totals()` |
| **D-13** | Operación y liberación (Fase 8) | Respaldo diario local de 14 días más copia semanal cifrada fuera del servidor, hecha por el administrador; RPO 24 h y RTO 4 h como objetivos; prueba de restauración antes de operar y cada trimestre; aviso de privacidad publicado antes de la primera checada real | Otro proveedor de respaldo, otros objetivos RPO/RTO, otra retención |

## Puntos legales que requieren validación (no son decisión de Will, son confirmación con asesoría)

- Jornada máxima y **reducción gradual a 40 horas** (reforma publicada en el DOF el 1 de mayo de 2026): ver [investigación](../07-investigacion/reloj-checador-mexico.md).
- Vacaciones del art. 76 LFT y prima vacacional.
- Días de descanso obligatorio del art. 74 LFT y su pago.
- Conservación de controles de asistencia (art. 804 LFT).
- Obligaciones de la LFPDPPP vigente (aviso de privacidad, derechos ARCO, medidas de seguridad).

## Nota de la Fase 7: horas extra y tope semanal

Se pidió marcar como provisionales las reglas de horas extra y tope semanal. **No se implementaron:** ADR-006, SPEC-08 RN-REP-03 y CA-REP-05 prohíben horas extra y exigen que ningún reporte las contenga, y `CLAUDE.md` pide confirmar con Will cualquier regla legal antes de codificarla. Si Will decide incorporarlas (con la reforma de 40 horas del DOF del 1 de mayo de 2026 como punto de partida, por validar con asesoría), requiere una nueva ADR que sustituya a la ADR-006 y el cambio de CA-REP-05.

