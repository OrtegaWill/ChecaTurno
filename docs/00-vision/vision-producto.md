# Visión del producto

**Estado:** Propuesto · **Versión:** 0.1

## 1. Resumen

ChecaTurno es una plataforma mexicana de control de asistencia y registro de jornada laboral. Permite registrar entradas y salidas desde una computadora autorizada, administrar horarios, supervisar incidencias y preparar reportes semanales de horas para la prenómina.

La primera instalación es para **Bella Qeen**: un máximo de 10 empleados, una o más computadoras autorizadas en el centro de trabajo, hospedaje compartido en Hostinger.

## 2. Problema

Un negocio pequeño suele llevar la asistencia en papel, en hojas de cálculo o de memoria. Eso genera tres problemas:

- Las horas se pueden alterar o discutir, y no hay evidencia confiable ante una revisión laboral.
- Calcular retardos, faltas y prenómina cada semana consume tiempo y produce errores.
- Las vacaciones y permisos se autorizan de palabra y después no se sabe qué se acordó.

## 3. Usuarios

| Usuario | Qué necesita | Cómo lo atiende ChecaTurno |
|---|---|---|
| **Empleado** | Checar rápido, sin trámites, y poder consultar sus propios registros y solicitar vacaciones o permisos | Reloj checador de dos pasos (número y NIP) y un portal personal |
| **Supervisor** | Saber quién llegó, revisar incidencias y autorizar solicitudes de su equipo | Panel de equipo con bandeja de pendientes |
| **Administrador** | Configurar la empresa, dar de alta empleados, controlar qué computadoras pueden checar, obtener la prenómina | Panel administrativo completo con auditoría |

## 4. Propuesta de valor

1. **Hora confiable:** la hora la genera siempre el servidor; el empleado no puede alterarla cambiando el reloj de la computadora.
2. **Solo desde equipos autorizados:** una computadora sin autorización no puede registrar asistencia, y una revocada deja de hacerlo al instante.
3. **Historial íntegro:** una checada nunca se edita ni se borra; las correcciones quedan como movimientos auditables con autor y motivo.
4. **Reglas claras y automáticas:** retardos, faltas y checadas omitidas se detectan solos; las personas revisan y justifican.
5. **Prenómina sin hojas de cálculo:** reporte semanal exportable a Excel y PDF.
6. **Simple y barato de operar:** un monolito Laravel en hosting compartido, sin servicios externos de pago.

## 5. Objetivos medibles de la versión 1

| Objetivo | Meta |
|---|---|
| Tiempo para registrar una checada | Menos de 10 segundos desde que el empleado llega al equipo |
| Checadas con hora tomada del servidor | 100 % |
| Checadas aceptadas desde equipos no autorizados o revocados | 0 |
| Tiempo para obtener la prenómina semanal | Menos de 2 minutos, sin captura manual |
| Cambios de configuración (empleados, horarios, nombre de empresa) sin tocar código | 100 % |

## 5.1 Lo que ChecaTurno no es

- No es un sistema de nómina: no calcula sueldos, impuestos, IMSS ni recibos.
- No maneja horas extra (decisión de negocio de Bella Qeen).
- No usa biometría (huella, rostro) ni geolocalización.
- No es una aplicación móvil ni expone una API pública.

## 6. Principios de diseño

1. **El servidor manda.** Hora, secuencia de eventos y autorización se deciden en el backend; la interfaz solo presenta.
2. **Lo ocurrido no se reescribe.** Se agrega un movimiento que explica el cambio.
3. **Lo mínimo necesario de datos personales.** Se recopila solo lo que la asistencia exige (LFPDPPP).
4. **Configurable sin programar.** Nombre de empresa, ubicación, horarios, festivos y tolerancias se editan desde la interfaz.
5. **Una versión pequeña y terminada** antes que una grande a medias.

## 7. Riesgos principales

| Riesgo | Mitigación |
|---|---|
| Una credencial de equipo se copia a otra computadora | Cookie `HttpOnly`/`Secure`/`SameSite`, token aleatorio con solo su hash en BD, revocación inmediata, restricción opcional por IP, auditoría de uso. Es una mitigación, no una garantía absoluta (ver SPEC-04) |
| Un empleado checa por otro (conoce su NIP) | NIP secreto, bloqueo por intentos, el supervisor revisa el reporte; fuera de alcance biometría |
| El hosting compartido limita PHP, cron o extensiones | Validación previa con lista de verificación (arquitectura, sección 7); decisión de Laravel 13 vs 12 condicionada a ello |
| Caída de internet en el centro de trabajo | Procedimiento de contingencia: registro en papel y captura posterior como corrección autorizada |
| Error en una regla legal | Las reglas legales se documentan como punto de partida y se confirman con asesoría antes de operar |
