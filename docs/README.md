# Documentación de ChecaTurno (SDD)

ChecaTurno se desarrolla con **Spec-Driven Development (SDD)**: primero se escribe y se acuerda qué debe hacer el sistema, y solo después se programa. Si el código y una especificación no coinciden, se corrige uno de los dos en el mismo pull request; nunca se deja la diferencia.

**Estado:** Fase 1 (Preparación y especificaciones), versión 0.1, 2 de diciembre de 2026. Las reglas legales (LFT, LFPDPPP) son un punto de partida y deben confirmarse con asesoría legal antes de operar.

## Mapa de la documentación

| Carpeta | Contenido | Entregable de Fase 1 |
|---|---|---|
| [`00-vision/`](00-vision/vision-producto.md) | Para qué existe el producto, a quién sirve, qué lo hace exitoso | Visión del producto |
| [`01-alcance/`](01-alcance/alcance-funcional.md) | Qué entra y qué no en la versión 1, módulos y roles | Alcance funcional |
| [`02-arquitectura/`](02-arquitectura/arquitectura-inicial.md) | Arquitectura, convenciones, validación de hosting | Arquitectura inicial |
| [`03-datos/`](03-datos/modelo-datos-revisado.md) | Revisión del SQL original, modelo revisado y DDL de referencia | Modelo de datos revisado |
| [`04-especificaciones/`](04-especificaciones/) | Especificaciones funcionales con criterios de aceptación | Especificaciones iniciales |
| [`05-plan-tecnico/`](05-plan-tecnico/plan-tecnico.md) | Fases 2 a 8, tareas, orden, pruebas y definición de terminado | Plan técnico |
| [`06-decisiones/`](06-decisiones/) | Registro de decisiones (ADR), contradicciones resueltas y decisiones pendientes | Decisiones de negocio |
| [`07-investigacion/`](07-investigacion/reloj-checador-mexico.md) | Investigación sobre relojes checadores web y requisitos en México | Apoyo a Fase 5 |
| [`08-operacion/`](08-operacion/despliegue-hostinger.md) | Despliegue (Hostinger y [HostGator](08-operacion/despliegue-hostgator.md)), respaldos y restauración, manual del administrador, aviso de privacidad (borrador) y pruebas finales | Fase 8 |
| `referencias/` | Material original aportado por Will (requisitos, mockups, SQL) sin modificar | Trazabilidad |

## Especificaciones

| ID | Documento | Fase de construcción |
|---|---|---|
| SPEC-01 | [Roles y permisos](04-especificaciones/SPEC-01-roles-permisos.md) | 2 |
| SPEC-02 | [Autenticación, seguridad y auditoría](04-especificaciones/SPEC-02-autenticacion-seguridad-auditoria.md) | 2 |
| SPEC-03 | [Empleados, horarios y configuración](04-especificaciones/SPEC-03-empleados-horarios-configuracion.md) | 3 |
| SPEC-04 | [Computadoras autorizadas](04-especificaciones/SPEC-04-computadoras-autorizadas.md) | 4 |
| SPEC-05 | [Reloj checador](04-especificaciones/SPEC-05-reloj-checador.md) | 5 |
| SPEC-06 | [Reglas de asistencia, incidencias y correcciones](04-especificaciones/SPEC-06-reglas-asistencia.md) | 5 y 7 |
| SPEC-07 | [Vacaciones y permisos](04-especificaciones/SPEC-07-vacaciones-permisos.md) | 6 |
| SPEC-08 | [Reportes, exportaciones y dashboard](04-especificaciones/SPEC-08-reportes-dashboard.md) | 2 (dashboard) y 7 |

## Convenciones del método SDD

1. **Una idea, un documento.** Cada especificación tiene un identificador (`SPEC-05`) y cada requisito uno propio (`RF-CHK-03`, `RNF-SEG-02`, `RN-ASI-07`). Los prefijos: `RF` funcional, `RNF` no funcional, `RN` regla de negocio.
2. **Criterios de aceptación verificables.** Escritos como *Dado / Cuando / Entonces*. Cada criterio se convierte en al menos una prueba Pest; el nombre de la prueba cita el identificador.
3. **Trazabilidad.** El pull request que implementa un requisito lo cita en su descripción. Un requisito sin prueba no está terminado.
4. **Estados.** Cada documento declara su estado: `Borrador`, `Propuesto` (esperando confirmación de Will), `Aprobado` o `Implementado`.
5. **Cambios.** Un cambio de comportamiento empieza por la especificación y, si es una decisión de peso, por un ADR en [`06-decisiones/registro-adr.md`](06-decisiones/registro-adr.md).
6. **Idioma.** Documentos, interfaz y mensajes en español de México; código, tablas y columnas en inglés.

## Glosario

- **Checada:** registro de entrada o salida de un empleado.
- **Reloj checador / kiosco:** la pantalla pública de registro que se abre en una computadora autorizada.
- **Computadora autorizada:** equipo al que un administrador entregó una credencial para registrar checadas.
- **NIP:** número de identificación personal del empleado para checar.
- **Jornada abierta:** entrada sin salida registrada todavía.
- **Fecha laboral:** día al que pertenece una jornada; para una jornada que cruza la medianoche es el día de la entrada.
- **Incidencia:** retardo, falta, checada omitida, salida anticipada u otra anomalía que revisa una persona.
- **Prenómina:** resumen semanal de asistencia que Bella Qeen usa para preparar el pago; ChecaTurno no calcula sueldos.
