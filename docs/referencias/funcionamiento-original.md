Funcionamiento de la computadora checadora
Aquí simplificaremos el control de dispositivos: no habrá asociación de empleados a computadoras. Existirá una única computadora autorizada para registrar la asistencia de todos.
Validación de dispositivo

Laravel verifica la llave UUID almacenada de manera segura y el estado de autorización.
Identificación del empleado

El empleado ingresa su número de empleado y su NIP personal.
Registro de asistencia

Laravel obtiene la hora del servidor y registra la entrada o salida correspondiente.
¿Cómo funcionaría la llave UUID?
1. Al instalar el sistema se genera una llave UUID única.
2. Se registra en la base de datos como dispositivo autorizado.
3. La computadora checadora conserva su credencial de autorización.
4. Cada solicitud de asistencia valida la credencial en el backend.
5. Si la llave es inválida, está revocada o no corresponde, se rechaza la checada.
Una consideración importante: el UUID por sí solo no identifica físicamente una PC. Si se almacena en JavaScript o en el navegador, puede copiarse a otra computadora. Para mejorar la seguridad recomiendo guardar un token secreto aleatorio en el navegador de la PC autorizada, mediante una cookie HttpOnly, Secure y SameSite, con validación en Laravel. También se puede restringir el acceso al checador por IP o red cuando sea posible.

Esto permite mantener un único equipo autorizado sin administrar diez dispositivos diferentes.
3. Módulos y actividades ajustados al proyecto
Con tus condiciones, estos serían los módulos definitivos de la primera versión.

Módulo	Funcionalidades
Dashboard	Resumen diario de asistencia, faltas, retardos y solicitudes pendientes.
Checador	Entrada y salida desde la PC autorizada, identificación por empleado y NIP.
Empleados	Altas, bajas, edición, departamento, puesto y horarios.
Horarios	Jornada fija, hora de entrada, salida y tolerancia.
Vacaciones	Saldos, solicitudes, aprobación y calendario.
Permisos	Solicitudes, motivos, autorización y seguimiento.
Incidencias	Faltas, retardos, omisiones y justificaciones.
Reportes	Asistencia diaria, mensual, faltas, retardos y horas trabajadas.
Exportaciones	Excel y PDF.
Administración	Usuarios, roles, catálogos y parámetros.
Auditoría	Registro de accesos, cambios y autorizaciones.

Roles de usuario
Rol	Facultades
Administrador	Acceso completo, configuración y administración.
Supervisor / Jefe	Consulta de empleados a su cargo, aprobación de permisos y vacaciones, revisión de incidencias.
Empleado	Registrar asistencia, consultar sus registros, solicitar vacaciones y permisos.

La PC checadora tendrá una pantalla pública de registro, pero no permitirá consultar información administrativa ni reportes.

4. Manejo de fecha y hora
No necesitas contratar un servidor de tiempo mexicano adicional.

La solución recomendada es:
1. El hosting mantiene sincronizado el reloj del servidor.
2. Laravel obtiene la fecha y hora del servidor, nunca del navegador.
3. La aplicación trabaja con la zona America/Mexico_City.
4. Los registros se guardan como instantes UTC y se presentan en horario local.
5. Todas las operaciones de entrada y salida utilizan la misma fuente de tiempo.
Así se evita que el empleado pueda alterar su hora modificando el reloj de Windows.

Una precisión: en hosting compartido normalmente no tendrás permisos para configurar NTP directamente. La sincronización del reloj corresponde al proveedor de hosting. Podemos verificar la consistencia del reloj desde la aplicación y registrar alertas si hay desviaciones.
5. Modelo de datos preliminar
Propongo comenzar con estas tablas MySQL:
Tabla	Propósito
users	Cuentas de acceso al sistema.
employees	Información de empleados.
roles	Roles de usuario.
permissions	Permisos de acceso.
employee_schedules	Horarios laborales.
attendance_records	Entradas y salidas.
device_authorizations	UUID, credencial y estado de la PC autorizada.
vacation_balances	Saldos de vacaciones.
vacation_requests	Solicitudes de vacaciones.
permission_requests	Solicitudes de permisos.
incident_types	Catálogo de incidencias.
attendance_incidents	Faltas, retardos y omisiones.
holidays	Días festivos.
audit_logs	Historial de operaciones.
system_settings	Configuración general.

También contemplaría los campos de aprobación, usuario responsable, fecha de autorización, motivo y estatus en las solicitudes correspondientes.

Una regla importante: las checadas originales no deben eliminarse ni sobrescribirse cuando exista una corrección. Se debe conservar el registro original y generar un movimiento de corrección auditable.
6. Ajuste de versión Laravel para Hostinger
Una actualización importante respecto a la propuesta inicial: a octubre de 2026, recomiendo evaluar Laravel 13 con PHP 8.3 o superior, en lugar de iniciar directamente con Laravel 12. Laravel 13 requiere PHP 8.3 y tiene soporte de seguridad previsto hasta 2028

mantener el proyecto como un monolito Laravel, sin Angular, sin microservicios y sin API independiente. Para diez empleados y una computadora checadora, esta arquitectura es suficiente, económica y fácil de mantener.

DUDAS
. ¿Se  necesita registrar salida y regreso de comida? colocalo como opcion configurable, pero de inicio solo entrada y salida
Regla funcional: configuración de checadas
Se agregará un parámetro en el módulo de Administración:

Configuración → Asistencia → Tipo de jornada
Configuración	Comportamiento
Solo entrada y salida	Predeterminado
 Dos registros diarios.
Entrada, salida a comida, regreso y salida	Cuatro registros diarios.

Cambios en el desarrollo
Se contemplan estas actividades adicionales:
- Crear parámetro enable_meal_break en system_settings.
- Implementar secuencias de checadas configurables.
- Validar que los movimientos sigan el orden correspondiente.
- Calcular tiempo trabajado descontando comida cuando aplique.
- Adaptar reportes y exportaciones Excel.
- Evitar cambiar la configuración de jornadas que ya tengan registros sin un procedimiento controlado.
Decisión incorporada: el sistema será flexible para ambos esquemas, pero comenzará operando exclusivamente con entrada y salida.

1. Reglas de negocio confirmadas
Aspecto	Regla definida
Número de empleados	Máximo 10
Registro de asistencia	Una PC compartida y autorizada
Identificación del empleado	Número de empleado y NIP personal
Hora de checada	Generada por el servidor de Hostinger
Jornada inicial	Entrada y salida
Registro de comida	Configurable, deshabilitado inicialmente
Horas extra	No se manejan
Vacaciones	El administrador captura y actualiza los saldos
Solicitudes de vacaciones	El empleado solicita y el supervisor autoriza
Permisos	El empleado solicita y el supervisor autoriza
Reportes	Principalmente semanales
Base de datos	MySQL
Backend	Laravel
Interfaz	Blade, Bootstrap 5 y JavaScript
Hosting	Hostinger

2. Lógica funcional definitiva
A. Asistencia
- El empleado se identifica con su número y NIP.
- El sistema valida que la solicitud provenga de la PC autorizada.
- El servidor genera la fecha y hora del registro.
- Se valida que el movimiento corresponda al siguiente evento permitido.
- Se confirma el registro y se limpia la información del empleado en pantalla.
La configuración inicial permitirá únicamente:
1. Entrada.
2. Salida.
La opción de comida quedará preparada para habilitar posteriormente cuatro movimientos: entrada, salida a comida, regreso de comida y salida laboral.
B. Horarios e incidencias
- Cada empleado tendrá un horario asignado.
- Se calcularán retardos con base en la hora de entrada y la tolerancia configurada.
- Se identificarán faltas cuando no exista una asistencia válida.
- Se podrán registrar justificaciones y correcciones autorizadas.
- No habrá cálculo, acumulación ni autorización de horas extra.
C. Vacaciones y permisos
- El administrador será responsable de capturar y actualizar los saldos de vacaciones.
- El empleado podrá consultar su saldo y enviar solicitudes.
- El supervisor podrá aprobar o rechazar las solicitudes.
- Se conservará el historial de solicitudes, autorizaciones y movimientos de saldo.
- Los permisos seguirán un flujo similar de solicitud y autorización.
D. Reportes
El periodo principal será semanal, con filtros para consultar:
- Asistencias por empleado.
- Entradas y salidas.
- Retardos.
- Faltas.
- Incidencias y justificaciones.
- Vacaciones y permisos.
- Resumen general de asistencia.
Se contemplarán exportaciones a Excel y PDF.
3. Siguiente etapa: diseño de base de datos
Mi recomendación es continuar con el diseño técnico en este orden:
1. Modelo entidad-relación
   
   Definir entidades, atributos, relaciones y cardinalidades.
2. Modelo relacional MySQL
   
   Definir tablas, llaves primarias, llaves foráneas, índices y restricciones.
3. Diccionario de datos
   
   Documentar cada tabla y campo, incluyendo reglas de validación.
4. Script DDL
   
   Generar el SQL completo para crear la base de datos.
5. Arquitectura Laravel
   
   Definir modelos, controladores, servicios, middleware, políticas y estructura de módulos.

   