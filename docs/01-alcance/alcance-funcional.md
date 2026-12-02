# Alcance funcional

**Estado:** Propuesto · **Versión:** 0.1

## 1. Configuración inicial (valores de fábrica)

| Parámetro | Valor | Editable |
|---|---|---|
| Nombre del sistema | ChecaTurno | No (marca) |
| Empresa | Bella Qeen | Sí, por el administrador; se refleja en el reloj checador |
| Ubicación | México (texto libre, por ejemplo ciudad y estado) | Sí, por el administrador; se refleja en el reloj checador |
| Zona horaria | America/Mexico_City | Sí (ver decisión pendiente D-5 por si Bella Qeen está en zona fronteriza) |
| Registro de comida | Deshabilitado | Sí, con procedimiento controlado |
| Eventos permitidos | Entrada y salida | Derivado del registro de comida |
| Horas extra | No aplican | No: no existe el concepto ni su configuración |
| Máximo de empleados | 10 | Es un supuesto de diseño, no un límite técnico |

## 2. Módulos de la versión 1

| Módulo | Contenido | Fase |
|---|---|---|
| Autenticación y roles | Inicio y cierre de sesión, recuperación de contraseña, 3 roles | 2 |
| Dashboard administrativo | Resumen del día: presentes, ausentes, retardos, solicitudes e incidencias pendientes | 2 |
| Auditoría y logs | Bitácora de accesos, cambios y autorizaciones; logs técnicos sin datos personales | 2 |
| Empleados | Alta, edición, baja lógica, número de empleado, NIP, estado, departamento, puesto, supervisor | 3 |
| Departamentos y puestos | Catálogos | 3 |
| Horarios | Jornada por día de la semana, tolerancia, asignación con vigencia | 3 |
| Días festivos | Calendario editable | 3 |
| Configuración de empresa | Nombre, ubicación, zona horaria, parámetros de asistencia | 3 |
| Computadoras autorizadas | Códigos de activación, activación desde navegador, varias PC, desactivar, revocar, reautorizar | 4 |
| Reloj checador | Pantalla pública de entrada y salida con número de empleado y NIP | 5 |
| Asistencia | Secuencia de eventos, cálculo de retardos, faltas, horas trabajadas, jornadas abiertas | 5 |
| Incidencias y correcciones | Revisión, justificación, correcciones auditables | 6 |
| Vacaciones y permisos | Saldos capturados por el administrador, solicitudes, autorización | 6 |
| Reportes y exportaciones | Reporte semanal, prenómina, Excel y PDF | 7 |
| Portal del empleado | Consulta de sus registros, saldo, solicitudes | 6 |

## 3. Roles (resumen)

| Rol | Acceso |
|---|---|
| Administrador | Control total |
| Supervisor | Supervisión de su equipo y autorizaciones |
| Empleado | Funciones personales y checador |

El detalle por funcionalidad está en [SPEC-01](../04-especificaciones/SPEC-01-roles-permisos.md).

## 4. Fuera de alcance de la versión 1

- Cálculo y autorización de **horas extra** (decisión de negocio).
- Cálculo de **nómina**, impuestos, IMSS, recibos o timbrado.
- **Biometría**, fotografía al checar y geolocalización.
- Aplicación móvil, API pública, microservicios, Angular o similares (se mantiene el monolito).
- **Modo sin conexión** para el reloj: romper la regla de hora del servidor. La contingencia es manual (ver SPEC-05).
- **Turnos rotativos** semanales complejos: la v1 soporta un horario fijo por empleado con vigencia; cambiar de horario es asignar otro con fecha.
- Registro de **comida** operativo (queda preparado y deshabilitado).
- Cálculo automático de días de vacaciones por antigüedad (el administrador captura el saldo; se documenta la regla legal como apoyo).
- Incapacidades IMSS como flujo propio: se manejan como justificación de incidencia por el administrador, con nota.
- Autenticación de dos factores (recomendada para administradores, propuesta para v1.1).
- Multiempresa: una instalación atiende a una empresa.

## 5. Supuestos

1. Bella Qeen opera en una sola ubicación con una o más computadoras de checado.
2. La semana laboral para reportes es de lunes a domingo (semana ISO, como muestra el mockup).
3. Todos los empleados checan; no hay empleados exentos de registro.
4. El supervisor de cada empleado es un empleado con rol Supervisor, asignado en su ficha.
5. El administrador es quien captura saldos de vacaciones y festivos.
