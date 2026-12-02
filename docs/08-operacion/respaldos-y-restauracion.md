# Respaldos y prueba de restauración

**Estado:** Propuesto · **Fase:** 8 · **Requisitos:** H10, D-8, LFPDPPP (medidas de seguridad)

Un respaldo que nunca se restauró es una suposición. Este procedimiento obliga a **probar la restauración** antes de la puesta en marcha y cada trimestre.

## 1. Qué se respalda y dónde

| Capa | Qué | Quién | Frecuencia |
|---|---|---|---|
| Plan de hosting | Copia automática del plan (H10) | Hostinger | Según el plan; no se controla desde ChecaTurno |
| Volcado propio | `php artisan db:backup --verify --keep=14` → `storage/app/private/backups/checaturno-AAAAMMDD-HHMMSS.sql.gz` | Cron (2:30) | Diaria, 14 días de retención local |
| Copia fuera del servidor | Descargar el último `.sql.gz` (administrador de archivos de hPanel o SFTP; ChecaTurno no ofrece descarga desde la web, a propósito) y guardarlo cifrado en otro lugar | Administrador | Semanal (mínimo) |

- El volcado incluye **todas** las tablas (checadas, auditoría, usuarios con contraseñas cifradas) y rutinas, con `--single-transaction` para no bloquear el reloj.
- Contiene datos personales: guarde las copias **cifradas** (7-Zip/VeraCrypt con contraseña larga) y nunca por correo ni en carpetas compartidas. El archivo local tiene permisos `600`.
- La contraseña de la base viaja por variable de entorno del proceso, no por línea de comandos ni logs.
- Si `mysqldump` no existe en el hosting, `db:backup` falla con un aviso en el panel y en **Eventos de seguridad** (`BACKUP_FAILED`); en ese caso use el respaldo del plan y un volcado desde phpMyAdmin (Exportar → Personalizado → incluir estructura y datos).
- Cada respaldo exitoso queda en **Auditoría** (`backup.created`) con su tamaño.
- No se purgan checadas ni auditoría en la v1 (D-8): los respaldos antiguos fuera del servidor se conservan según indique la asesoría legal de Bella Qeen.

## 2. Prueba de restauración (obligatoria antes de operar)

Nunca restaure sobre la base de producción para «probar». Use una base **vacía y distinta** (en hPanel cree `checaturno_prueba`).

1. Descargue el último respaldo y descífrelo.
2. Verifique que se lee: `gzip -t checaturno-….sql.gz && echo OK`.
3. Restaure en la base de prueba:
   ```bash
   gunzip -c checaturno-….sql.gz | mysql -h HOST -u USUARIO -p checaturno_prueba
   ```
4. Compare contra producción (en cada base):
   ```sql
   SELECT COUNT(*) FROM employees;
   SELECT COUNT(*) FROM attendance_records;
   SELECT MAX(punched_at) FROM attendance_records;
   SELECT COUNT(*) FROM audit_logs;
   ```
   Los conteos de la prueba deben ser **iguales o menores** a producción únicamente por lo ocurrido después del respaldo, y `MAX(punched_at)` debe coincidir con la última checada previa al respaldo.
5. Opcional pero recomendado: apunte una copia de la aplicación a la base de prueba (`DB_DATABASE=checaturno_prueba`), inicie sesión como administrador y abra el reporte semanal de una semana pasada; debe coincidir con el de producción.
6. Borre la base de prueba y el respaldo descifrado del equipo usado.
7. Registre el resultado en la tabla de abajo.

### Bitácora de pruebas de restauración

| Fecha | Quién | Respaldo (archivo, tamaño) | Resultado | Notas |
|---|---|---|---|---|
| _pendiente: antes de la puesta en marcha_ | | | | |

## 3. Recuperación ante desastre

| Situación | Acción |
|---|---|
| Se borró o dañó información | `php artisan down`; restaurar el respaldo más reciente en la base **de producción** solo tras respaldar el estado actual; `php artisan up`. Informe a Will qué ventana de checadas se perdió |
| Servidor perdido | Nuevo hosting → [despliegue](despliegue-hostinger.md) → restaurar el último respaldo fuera del servidor → `checaturno:preflight` |
| Checadas perdidas por la ventana entre respaldos | Se recuperan con **correcciones** (entrada manual con motivo) a partir de lo que cuenten los empleados; nunca se inventan |
| Sospecha de filtración del respaldo | Cambiar contraseñas de la base y de los usuarios, rotar el NIP de los empleados (restablecer desde la ficha) y avisar según el aviso de privacidad |

**Objetivos propuestos (a confirmar con Bella Qeen):** pérdida máxima de datos 24 h (RPO); restauración en menos de 4 h (RTO).
