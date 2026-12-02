Fase 1. Análisis y definición de reglas
Duración estimada: 2–3 días

Planeación

- Definir el flujo de entrada, salida y descansos.
- Establecer horarios laborales, tolerancias y reglas para retardos.
- Definir cómo se calculan faltas, vacaciones, permisos y horas extra.
- Identificar los roles de usuario y sus permisos.
- Definir los reportes necesarios y sus filtros.
- Establecer la política de autorización de computadoras.
- Definir el periodo de asistencia: diario, semanal o quincenal.
Entregable: documento de requerimientos funcionales y reglas de negocio.

Fase 2. Diseño de base de datos
Duración estimada: 2–3 días

MySQL

- Diseñar tablas de usuarios, empleados, roles y permisos.
- Diseñar tablas de horarios, jornadas y asignaciones.
- Crear tablas para entradas, salidas y descansos.
- Crear tablas de vacaciones, permisos y solicitudes.
- Diseñar catálogos de incidencias y días festivos.
- Crear tablas de computadoras autorizadas.
- Crear bitácora de auditoría.
- Definir llaves, índices, relaciones y restricciones.
- Preparar scripts SQL para crear la estructura inicial.
Entregable: modelo entidad-relación y script DDL de MySQL.

Fase 3. Configuración del entorno y seguridad
Duración estimada: 2–3 días

Infraestructura

- Configurar repositorio Git y ambientes de desarrollo y producción.
- Configurar conexión segura entre API y MySQL.
- Configurar HTTPS, variables de entorno y secretos.
- Sincronizar el reloj del servidor mediante NTP.
- Configurar la zona horaria de México.
- Implementar inicio y cierre de sesión.
- Implementar recuperación de contraseña y políticas de contraseñas.
- Crear roles iniciales: administrador, supervisor y empleado.
Entregable: entorno funcional y mecanismo base de autenticación y autorización.

Fase 4. Administración de usuarios y empleados
Duración estimada: 3–4 días

Administración

- Crear, editar, consultar y desactivar empleados.
- Administrar número de empleado, nombre, departamento y puesto.
- Asignar usuario de acceso a cada empleado.
- Administrar roles y permisos.
- Crear catálogos de departamentos, puestos y tipos de jornada.
- Asignar horarios individuales.
- Registrar altas, bajas y cambios de situación laboral.
Entregable: módulo administrativo de empleados y usuarios.

Fase 5. Control de computadoras autorizadas
Duración estimada: 2–4 días

Seguridad crítica

- Registrar cada computadora autorizada y asociarla a uno o varios empleados, según las reglas definidas.
- Implementar un proceso de vinculación inicial que requiera autorización administrativa.
- Generar una credencial de dispositivo única y revocable.
- Validar desde el servidor la credencial antes de aceptar una checada.
- Permitir bloquear, revocar o reemplazar computadoras.
- Registrar intentos desde equipos no autorizados.
- Crear una pantalla para consultar los equipos registrados.
Entregable: módulo de registro y validación de dispositivos.

Consideración técnica: no es suficiente validar solamente la dirección IP, el nombre del equipo o la información enviada por JavaScript, porque pueden falsificarse. Para una validación más robusta se recomienda una credencial de dispositivo protegida y revocable; si se requiere una garantía superior, puede evaluarse un certificado instalado en cada PC. Un navegador web por sí solo no puede demostrar de manera infalible la identidad física de una computadora.

Fase 6. Módulo de asistencia
Duración estimada: 4–5 días

Funcionalidad principal

- Mostrar fecha, hora y empleado autenticado.
- Obtener la hora de registro exclusivamente desde el servidor.
- Registrar entrada y salida con fecha y hora.
- Evitar entradas duplicadas y salidas sin entrada previa.
- Validar la secuencia de movimientos.
- Determinar retardos según el horario asignado.
- Detectar jornadas incompletas y registros faltantes.
- Mostrar al empleado su estado actual: sin entrada, trabajando o jornada concluida.
- Guardar el dispositivo, usuario y evento asociado a cada movimiento.
Entregable: pantalla de checada y servicios de registro de asistencia.

Fase 7. Vacaciones, permisos e incidencias
Duración estimada: 4–5 días

Recursos humanos

- Configurar reglas y saldos de vacaciones.
- Registrar solicitudes de vacaciones y permisos.
- Implementar aprobación y rechazo por parte del supervisor.
- Registrar incapacidades y ausencias justificadas, si se incluyen en el alcance.
- Registrar faltas justificadas e injustificadas.
- Generar incidencias por retardos, ausencias y checadas incompletas.
- Permitir correcciones autorizadas con motivo obligatorio.
- Mantener el historial de cambios y autorizaciones.
- Evitar que las vacaciones aprobadas se contabilicen como faltas.
Entregable: módulo de solicitudes, autorizaciones e incidencias.

Fase 8. Reportes y exportaciones
Duración estimada: 3–4 días

Consultas

- Reporte de asistencia por empleado y rango de fechas.
- Reporte diario de entradas y salidas.
- Reporte de retardos.
- Reporte de faltas justificadas e injustificadas.
- Reporte de vacaciones y permisos.
- Reporte de incidencias pendientes y resueltas.
- Resumen de horas trabajadas por periodo.
- Filtros por empleado, departamento, fecha y estatus.
- Exportación a Excel .xlsx y, si se requiere, PDF.
- Resumen para revisión de prenómina.
Entregable: módulo de reportes con exportación de archivos.

Fase 9. Auditoría, pruebas y liberación
Duración estimada: 4–5 días

Calidad

- Registrar quién crea, modifica, autoriza o cancela registros.
- Probar accesos según los roles.
- Probar intentos de checada desde computadoras no autorizadas.
- Validar horarios, retardos, ausencias y días festivos.
- Probar solicitudes y saldos de vacaciones.
- Validar cálculos y exportaciones contra los datos originales.
- Revisar seguridad, consultas SQL y manejo de errores.
- Configurar respaldos y probar la restauración de MySQL.
- Desplegar el sistema y documentar su operación.
- Capacitar al administrador y entregar manual de usuario.
Entregable: sistema desplegado, probado y documentado.


Menú principal
1. Inicio / Dashboard

Resumen de asistencia del día, empleados presentes, faltas, retardos, permisos e incidencias pendientes.

2. Checar asistencia

Entrada, salida, estado de jornada, fecha y hora del servidor.

3. Empleados

Directorio, altas, bajas, datos laborales, departamentos y horarios asignados.

4. Vacaciones y permisos

Solicitudes, aprobaciones, saldos e historial.

5. Incidencias

Faltas, retardos, omisiones de checada, correcciones y justificaciones.

6. Reportes y exportaciones

Asistencia, horas trabajadas, faltas, retardos, permisos, vacaciones y prenómina.

7. Computadoras autorizadas

Registro, vinculación, consulta, bloqueo y revocación de equipos.

8. Administración

Usuarios, roles, horarios, departamentos, catálogos, reglas de asistencia y parámetros del sistema.

9. Auditoría

Historial de accesos, cambios, autorizaciones y eventos de seguridad.

5. Reglas técnicas importantes
Fecha y hora del servidor
La hora nunca debe tomarse del reloj de la computadora del empleado. El backend debe generar la fecha y hora del registro, usando un reloj de servidor sincronizado y una zona horaria definida para México.
- El frontend solo muestra la hora.
- La API genera el momento oficial de la checada.
- La base de datos conserva el instante de registro de forma consistente.
- Los reportes convierten ese instante a la zona horaria de operación.
- Si el servidor pierde sincronización o presenta una desviación importante, se genera una alerta administrativa.
Se recomienda usar UTC para almacenar los instantes y America/Mexico_City para presentarlos, salvo que la operación esté en otra zona horaria mexicana.
Computadora autorizada
La validación debe ejecutarse en el backend en cada solicitud de asistencia. La interfaz no debe poder saltarse el control simplemente modificando el navegador.
Seguridad y auditoría
- Contraseñas almacenadas con hash seguro.
- Permisos verificados en el servidor.
- Protección contra CSRF, XSS y ataques de inyección SQL, según el mecanismo de autenticación elegido.
- Registro de modificaciones y aprobaciones.
- Transacciones para evitar checadas duplicadas por solicitudes simultáneas.
- Respaldos automáticos de MySQL y pruebas de recuperación.

Para acelerar la primera entrega, recomiendo implementar primero el inicio de sesión, los empleados, la autorización de computadoras y las checadas. Después, agregar vacaciones, incidencias y reportes. Así podrás validar el flujo esencial antes de completar los módulos restantes.
