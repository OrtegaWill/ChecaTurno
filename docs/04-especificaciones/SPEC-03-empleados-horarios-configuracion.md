# SPEC-03 · Empleados, horarios, festivos y configuración

**Estado:** Propuesto · **Fase:** 3 · **Depende de:** SPEC-01, SPEC-02

## 1. Empleados

| Campo | Regla |
|---|---|
| Número de empleado (`employee_code`) | Obligatorio, único, 1 a 6 dígitos numéricos (sin ceros a la izquierda significativos al teclear, se compara como texto normalizado). Sugerido automáticamente (siguiente disponible). **Inmutable** cuando el empleado tiene checadas. |
| Nombre, apellidos | Nombre y primer apellido obligatorios |
| Fecha de ingreso | Obligatoria |
| Departamento, puesto | Opcionales, de catálogos activos |
| Supervisor | Opcional; un empleado con rol Supervisor; no puede ser él mismo ni formar ciclos |
| Estado | `ACTIVE` (checa), `INACTIVE` (suspendido temporalmente: no checa), `TERMINATED` (baja: fecha de baja obligatoria) |
| NIP | Ver sección 2 |
| Contacto | Teléfono y correo de contacto opcionales; el acceso al portal usa el correo de la cuenta de usuario |

- **RF-EMP-01** El administrador da de alta, edita, desactiva y da de baja empleados desde la interfaz, sin modificar código.
- **RF-EMP-02** Nunca se elimina un empleado con historial; la baja es lógica (`TERMINATED`) y conserva todo.
- **RF-EMP-03** Al crear el empleado se puede crear su cuenta de usuario (correo + rol); sin cuenta, el empleado solo puede checar.
- **RF-EMP-04** Listado con búsqueda por número y nombre, y filtros por estado, departamento y supervisor.
- **RF-EMP-05** Un empleado en baja no puede checar ni iniciar sesión (RN-ROL-06); reactivarlo requiere acción explícita y auditoría.
- **RN-EMP-01** Los datos personales se limitan a lo necesario para asistencia (LFPDPPP); no se captura CURP, RFC, NSS, domicilio ni datos de salud en la v1.

## 2. NIP personal

- **RN-NIP-01** Numérico de 6 dígitos (propuesta; configurable de 4 a 8, D-2). Se guarda solo su hash.
- **RN-NIP-02** El administrador lo asigna o restablece. El sistema lo genera aleatorio y se **muestra una sola vez** al administrador para entregarlo al empleado; queda `nip_must_change = 1`.
- **RN-NIP-03** En su primer uso el empleado debe cambiarlo; el cambio se hace en el propio checador tras identificarse (pantalla "Elige tu NIP nuevo") o en el portal.
- **RN-NIP-04** Rechazar NIP triviales (`000000`, `123456`, repetidos, ascendentes, fecha de nacimiento no disponible) y el igual al anterior.
- **RN-NIP-05** Bloqueo tras 5 intentos fallidos seguidos por 5 minutos; el contador se restablece con un acierto. El administrador puede desbloquear.
- **RN-NIP-06** El NIP no es único entre empleados: la identificación es el par número + NIP.

## 3. Departamentos y puestos

- **RF-CAT-01** Alta, edición, activar y desactivar. No se borra un departamento o puesto con empleados asociados.
- **RF-CAT-02** Sin departamentos ni puestos precargados salvo "General" (departamento) para facilitar el arranque (propuesta).

## 4. Horarios

Un **horario** es una plantilla con una hora de entrada y de salida por cada día de la semana en que se trabaja, más la tolerancia de retardo.

- **RF-HOR-01** CRUD de horarios: nombre, tolerancia en minutos, días con entrada y salida (lunes a domingo; un día sin fila es día de descanso).
- **RF-HOR-02** Si la salida es menor que la entrada, la jornada termina al día siguiente (se muestra una marca "termina al día siguiente").
- **RF-HOR-03** **Asignación** a un empleado con fecha de inicio y fin opcional. Cambiar de horario es cerrar la asignación vigente (fecha fin) y crear otra. Las asignaciones de un empleado **no se traslapan**; se valida en una transacción.
- **RF-HOR-04** Un empleado activo sin horario vigente puede checar, pero no genera retardos ni faltas; aparece una advertencia en el dashboard ("Sin horario asignado").
- **RF-HOR-05** No se puede editar un horario ya usado en el pasado de forma que cambie el cálculo histórico: editar un horario con asignaciones que ya tienen días evaluados crea una **nueva versión** (nuevo horario) y reasigna hacia adelante (el sistema guía el proceso). *Alternativa simple aceptable en v1:* bloquear la edición de horarios con historial y pedir duplicarlos.
- **RN-HOR-01** La jornada semanal legal máxima y la reducción gradual a 40 horas (reforma publicada en 2026) se muestran como **advertencia informativa** al capturar un horario cuya suma semanal exceda el máximo vigente; no bloquea (ver investigación, sección 5).

## 5. Días festivos

- **RF-FES-01** Calendario editable por el administrador: fecha única, nombre, pagado (sí/no).
- **RF-FES-02** Botón "Sembrar festivos obligatorios del año" (art. 74 LFT, punto de partida a confirmar): 1 de enero; primer lunes de febrero; tercer lunes de marzo; 1 de mayo; 16 de septiembre; tercer lunes de noviembre; 25 de diciembre; y 1 de octubre en el cambio de poder ejecutivo federal (próximo: 2030). Para 2027: 1 ene, 1 feb, 15 mar, 1 may, 16 sep, 15 nov, 25 dic. Para 2026 ya sembrados: 1 ene, 2 feb, 16 mar, 1 may, 16 sep, 16 nov, 25 dic.
- **RN-FES-01** En un día festivo no se generan faltas ni retardos. Si el empleado checa, se genera la marca `HOLIDAY_WORKED` para que la prenómina lo revise (el pago adicional lo calcula quien hace la nómina; ChecaTurno solo señala el día).

## 6. Configuración de empresa y asistencia

Pantalla **Administración → Configuración**, con secciones. Valores de fábrica en el [alcance](../01-alcance/alcance-funcional.md).

| Sección | Parámetro | Validación | Efecto |
|---|---|---|---|
| Empresa | Nombre de la empresa | Texto 2–80 | **Se refleja automáticamente en el encabezado del reloj checador** y en reportes |
| Empresa | Ubicación | Texto 2–80 | **Se refleja automáticamente en el encabezado del reloj checador** |
| Empresa | Zona horaria | Lista de zonas de México | Cambia presentación y fecha laboral hacia adelante |
| Asistencia | Registro de comida | Sí/No (default No) | Ver 6.1 |
| Asistencia | Tolerancia por defecto | 0–60 min | Valor sugerido al crear horarios |
| Asistencia | Intervalo mínimo entre checadas | 1–30 min (default 5) | SPEC-06 |
| Asistencia | Máximo de jornada abierta | 8–24 h (default 16) | SPEC-06 |
| Seguridad | Longitud del NIP, intentos, bloqueo | Rangos | SPEC-03 §2 |
| Seguridad | Restricción por IP del checador | Sí/No y lista | SPEC-04 |

- **RF-CFG-01** Guardar un cambio de nombre o ubicación actualiza el reloj **en la siguiente carga o resincronización** (como máximo 5 minutos con el reloj ya abierto); se invalida la caché de configuración al guardar.
- **RF-CFG-02** Todo cambio de configuración queda en auditoría con valor anterior y nuevo.
- **RF-CFG-03** "Horas extra" no tiene interruptor ni campo: el concepto no existe en la v1.
- **RF-CFG-04** El nombre del sistema "ChecaTurno" es fijo (marca). Se muestra junto al nombre de la empresa, como en el mockup vigente.

### 6.1 Cambiar el registro de comida (procedimiento controlado)

1. Solo el administrador, con confirmación explícita y motivo.
2. Solo si **no hay jornadas abiertas** en ese momento.
3. Se aplica a partir de las 00:00 del día siguiente (hora local), para que ninguna jornada mezcle esquemas.
4. Cada checada conserva su tipo; los reportes manejan ambos esquemas, calculando tiempo trabajado descontando la comida cuando aplica.
5. Queda en auditoría.

## 7. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| CA-EMP-01 | Cuando el administrador crea un empleado con número y horario, entonces puede checar de inmediato con el NIP entregado, sin tocar código. |
| CA-EMP-02 | Dado un empleado con checadas, cuando se intenta cambiar su número de empleado o borrarlo, entonces se rechaza. |
| CA-EMP-03 | Cuando se asigna un horario cuya vigencia traslapa con otro del mismo empleado, entonces se rechaza con mensaje. |
| CA-EMP-04 | Cuando el administrador restablece un NIP, entonces ve el NIP una sola vez y el empleado debe cambiarlo en su primer uso. |
| CA-CFG-01 | Cuando el administrador cambia el nombre de empresa y la ubicación, entonces el reloj checador abierto muestra los nuevos valores en ≤ 5 minutos y uno recién abierto, de inmediato. |
| CA-CFG-02 | Dado un empleado con jornada abierta, cuando se intenta activar el registro de comida, entonces se rechaza. |
| CA-FES-01 | Dado un festivo cargado, cuando se evalúa ese día, entonces nadie genera falta ni retardo. |
| CA-FES-02 | Dado el 3.er lunes de marzo de 2027, cuando se siembran festivos, entonces se crea el 15/03/2027. |
