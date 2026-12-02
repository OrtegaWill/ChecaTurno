# Manual del administrador

**Estado:** Propuesto · **Fase:** 8 · **Para:** quien administra ChecaTurno en Bella Qeen (rol Administrador)

Este manual explica cada tarea en el orden en que se necesita. Los nombres entre «» son los del menú lateral. Para dudas de fondo vea [`FUNCIONAMIENTO`](../referencias/funcionamiento-original.md) y las especificaciones en `docs/04-especificaciones/`.

## 1. Primer día: puesta en marcha

Haga estos pasos **en este orden**:

1. **«Configuración»**: nombre de la empresa, ubicación y **zona horaria** (D-5). Revise tolerancia de retardo (10 min por defecto), intervalo mínimo entre checadas (5 min) y duración máxima de jornada abierta (16 h). El registro de comida viene apagado.
2. **«Departamentos» y «Puestos»**: cree los de la empresa.
3. **«Horarios»**: cree cada horario (días laborales, hora de entrada y salida, descanso). Un horario puede duplicarse para hacer variantes.
4. **«Festivos»**: use «Sembrar» para cargar los días de descanso obligatorio del año y añada los propios de la empresa. **Confirme las fechas con su asesoría** antes de depender de ellas.
5. **«Empleados» → Nuevo**: capture nombre, número de empleado, departamento, puesto, **supervisor** y horario. Al guardar, la pantalla muestra el **NIP inicial una sola vez**: entréguelo en persona; el empleado debe cambiarlo en su primera checada. Si se pierde, use «Restablecer NIP» en la ficha.
6. **«Usuarios»**: cree las cuentas de acceso para supervisores y para quien consulte reportes. Un empleado no necesita cuenta para checar; solo si quiere ver «Mi asistencia» y pedir vacaciones o permisos.
7. **«Saldos de vacaciones»**: capture el saldo inicial de cada empleado con su motivo (por ejemplo, «saldo al implantar el sistema»).
8. **«Computadoras»**: ver §2.

## 2. Computadoras autorizadas (el reloj)

Solo una computadora autorizada puede registrar checadas.

1. «Computadoras» → **Nueva**: ponga un nombre reconocible («Recepción»). Se genera un **código de activación de un solo uso** con vigencia corta.
2. En la PC de recepción abra `https://su-dominio/reloj/activar`, escriba el código. La computadora queda **Activa** y el navegador guarda una credencial interna.
3. Desde ahí `https://su-dominio/reloj` muestra el reloj. Déjelo abierto en pantalla completa.

Acciones:

| Acción | Cuándo |
|---|---|
| **Desactivar / Reactivar** | Mantenimiento o cierre temporal |
| **Nuevo código** | Cambió de navegador o limpió datos del navegador |
| **Revocar** | Equipo perdido, robado o dado de baja: **no se puede deshacer**; hay que crear uno nuevo |
| **Confirmar red** | El panel avisó de un cambio de red inusual y usted sabe que es legítimo |

El panel avisa cada mes que toca la **revisión de computadoras**: confirme que cada equipo activo sigue existiendo y es de confianza.

Nunca se muestra la credencial de un equipo ni el código ya usado. Si alguien le pide «el token», es una señal de fraude.

## 3. Operación diaria

- **Panel**: presentes, ausentes, retardos del día, solicitudes pendientes, incidencias abiertas y **alertas** (hora del servidor, cron detenido, respaldo fallido, equipos con red anómala).
- **«Incidencias»**: revise las abiertas. **Justificar** (con motivo) o **Rechazar**. También puede crear una incidencia manual.
- **«Solicitudes»**: apruebe o rechace vacaciones y permisos. Si el solicitante tiene supervisor, normalmente lo hace el supervisor; las del supervisor las aprueba usted.
- **«Calendario de vacaciones»**: vea quién falta y cuándo.
- **«Correcciones»**: una checada **nunca se edita ni se borra**. Si faltó una o está mal, se registra una corrección (anular, reemplazar o entrada manual) con **motivo obligatorio**. El supervisor la propone y **usted la aprueba**; si la propone usted, queda aprobada en el acto. Todo queda en la auditoría.
- **Cierre diario**: el sistema evalúa cada día ya cerrado (retardo, falta, checada omitida, salida anticipada, jornada abierta cerrada automáticamente, festivo o descanso trabajado) sin que usted haga nada.

## 4. Cierre de la semana y prenómina

1. Antes de exportar, revise «Incidencias» y «Correcciones» de la semana: lo pendiente se muestra como aviso en la prenómina (**«hay N incidencias sin revisar»**).
2. «Reportes» → **Prenómina (resumen semanal)** → elija la semana (lunes a domingo) → revise en pantalla → **Exportar** a Excel o PDF. La exportación queda en la auditoría (quién, cuándo, filtros).
3. Si después corrige algo de un periodo ya exportado, el sistema lo avisa en la corrección, en el día y en la prenómina: vuelva a exportar y avise a quien paga.
4. La prenómina muestra horas trabajadas, horas programadas y su diferencia **solo como dato informativo**. ChecaTurno **no calcula horas extra, prima dominical, pago de festivos ni sueldos**: quien prepara la nómina aplica esas reglas con el apoyo de su asesoría (D-7).

Otros reportes (semanal por empleado, entradas y salidas, retardos, faltas, incidencias, vacaciones y permisos, resumen) se exportan igual. Los archivos contienen datos personales: no los envíe por mensajería abierta ni los deje en carpetas compartidas.

## 5. Seguridad y datos personales

- Use contraseñas largas y únicas; cámbielas en «Mi cuenta». Tras 5 intentos fallidos de inicio de sesión en un minuto, el sistema limita nuevos intentos.
- «Auditoría» y «Eventos de seguridad» (solo administrador): cambios, exportaciones, accesos denegados, equipos rechazados. Revíselos al menos cada semana.
- Un empleado bloqueado por NIP erróneo: «Desbloquear NIP» en su ficha, después de verificar su identidad.
- Registre la **baja** desde la ficha, no borre, a quien deja la empresa: solo se puede eliminar una ficha capturada por error y sin historial, y las checadas se conservan (D-8).
- Los datos son personales: solo quien los necesita accede. Atienda las solicitudes de acceso, rectificación, cancelación u oposición (ARCO) según el [aviso de privacidad](aviso-privacidad-borrador.md).

## 6. Respaldos

Cada noche se genera un respaldo en el servidor. **Una vez por semana descárguelo (administrador de archivos de hPanel o SFTP, carpeta `storage/app/private/backups/`) y guárdelo cifrado fuera del servidor**, y haga la prueba de restauración trimestral. Ver [respaldos y restauración](respaldos-y-restauracion.md).

## 7. Problemas frecuentes

| Síntoma | Qué revisar |
|---|---|
| «Este equipo no está autorizado» en la pantalla del reloj | La computadora se desactivó o se limpió el navegador: «Nuevo código» y reactivar |
| La hora del reloj no coincide con la real | «Configuración» → zona horaria; el panel avisa si la hora del servidor se desvía |
| Un empleado «olvidó checar salida» | La jornada abierta se cierra sola al pasar el máximo y genera incidencia; corrija con una entrada manual (motivo obligatorio) |
| Ningún día se evalúa / faltas sin generar | Aviso del panel: el cron no corre. Ver [despliegue §5](despliegue-hostinger.md) |
| No llegan correos de recuperación de contraseña | SMTP sin configurar (`MAIL_*`); mientras tanto, restablezca contraseñas desde «Usuarios» |
| Alerta «el respaldo falló» | Ver [respaldos §1](respaldos-y-restauracion.md); descargue un volcado desde phpMyAdmin mientras tanto |
| Error con un número de incidente | Anote el número y repórtelo; no contiene datos personales |

## 8. Capacitación sugerida (90 min)

| Bloque | Tiempo | Para quién | Práctica |
|---|---|---|---|
| Checar entrada y salida, cambiar NIP | 10 min | Todos los empleados | Cada quien checa y cambia su NIP |
| Mi asistencia, vacaciones y permisos | 15 min | Empleados con cuenta | Solicitar y cancelar un permiso de prueba |
| Equipo, incidencias y solicitudes | 30 min | Supervisores | Justificar una incidencia; proponer una corrección |
| Alta de empleados, computadoras, prenómina, respaldos | 60 min | Administrador | Dar de alta a un empleado de prueba, exportar una prenómina, descargar un respaldo |
