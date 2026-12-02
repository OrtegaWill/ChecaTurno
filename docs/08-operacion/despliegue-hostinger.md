# Despliegue en Hostinger

**Estado:** Propuesto · **Fase:** 8 · **Depende de:** D-1 (plan de hosting) y la lista H1 a H12 de la [arquitectura](../02-arquitectura/arquitectura-inicial.md#7-validación-de-capacidades-del-hosting)

> **¿Su hosting es HostGator?** Use [despliegue-hostgator.md](despliegue-hostgator.md).

Este documento es la guía paso a paso para publicar ChecaTurno. **No se ha ejecutado contra un servidor real**: el plan de Hostinger de Bella Qeen sigue sin confirmarse (D-1). Cada paso marca qué comprobar; si algo no se cumple, ver la columna «Si falla» de la lista H1 a H12.

## 1. Antes de empezar

| Qué | Dónde | Resultado esperado |
|---|---|---|
| Versión de PHP | hPanel → Avanzado → Configuración de PHP | 8.3 o superior (H1) |
| Extensiones | misma pantalla | `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `bcmath`, `curl`, `zip`, `gd` (H2) |
| Límites | misma pantalla | `memory_limit` ≥ 256M, `max_execution_time` ≥ 60 (H8) |
| Base de datos | hPanel → Bases de datos | MySQL 8 o MariaDB 10.5+; anote nombre, usuario y contraseña (H5) |
| HTTPS | hPanel → SSL | Certificado activo y «Forzar HTTPS» (H7). Sin HTTPS no se activa el reloj |
| Raíz del dominio | hPanel → Dominios | Apunta a `public/` de la aplicación (H6) |
| Correo | hPanel → Correos | Buzón SMTP para la recuperación de contraseña (H9) |

## 2. Preparar el paquete

El servidor compartido no necesita Node ni Git. Se sube la aplicación **ya compilada**:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

Suba por Git, SSH o el administrador de archivos todo el proyecto **excepto** `.env`, `node_modules/`, `tests/` y `.git/`. La carpeta `public/build/` (activos de Vite) sí debe subirse.

## 3. Configurar `.env` en el servidor

Cree `.env` a partir de `.env.example` y fije al menos:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://reloj.ejemplo.com
APP_KEY=            # php artisan key:generate --force (una sola vez; guárdela en el gestor de contraseñas)
DB_CONNECTION=mysql
DB_HOST=… DB_PORT=3306 DB_DATABASE=… DB_USERNAME=… DB_PASSWORD=…
SESSION_SECURE_COOKIE=true
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=smtp  MAIL_HOST=… MAIL_PORT=… MAIL_USERNAME=… MAIL_PASSWORD=… MAIL_FROM_ADDRESS=…
LOG_LEVEL=warning
TRUSTED_PROXIES=*   # si Hostinger indica las IP de su proxy, póngalas aquí separadas por comas
```

- `.env` nunca se sube a Git ni se envía por correo. Permisos `600`.
- **La `APP_KEY` no se cambia después de operar**: cifra las sesiones y los enlaces de restablecimiento. Perderla no daña las checadas, pero cierra todas las sesiones.
- `app.timezone` queda en `UTC` (no se toca). La zona de la empresa es el ajuste `timezone` de **Configuración** (D-5).

## 4. Primera instalación

Con SSH (H3):

```bash
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force      # roles, ajustes, departamento inicial y tipos de incidencia (idempotente)
php artisan checaturno:create-admin
php artisan storage:link        # solo si algún día se publican archivos; hoy no es necesario
php artisan config:cache && php artisan route:cache && php artisan view:cache
chmod -R u+rwX storage bootstrap/cache
php artisan checaturno:preflight
```

Sin SSH, ejecute `migrate` y `create-admin` con un comando temporal del cron de hPanel y bórrelo después.

`checaturno:preflight` debe terminar **sin ninguna `[FALLA]`**. Los `[AVISO]` se revisan caso por caso (por ejemplo, el cron aparece como aviso hasta que corre por primera vez).

## 5. Cron (H4)

hPanel → Avanzado → Cron Jobs, cada minuto:

```
* * * * * cd /home/USUARIO/dominio && php artisan schedule:run >> /dev/null 2>&1
```

Ese único cron ejecuta: cierre diario de asistencia (cada minuto, idempotente), comprobación de hora (3:00), respaldo de la base (2:30). Si el hosting no ofrece cada minuto, use la frecuencia mínima disponible; el cierre diario se recupera hasta 14 días atrás (RF-ASI-05) y el panel avisa cuando no se ejecuta en más de 36 horas.

## 6. Verificación después de publicar

1. `php artisan checaturno:preflight` sin fallas.
2. Abrir `https://dominio/entrar`: carga con candado HTTPS y sin avisos de contenido mixto.
3. `https://dominio/.env`, `/storage/logs/laravel.log` y `/vendor/autoload.php` responden **404 o 403, nunca contenido** (H6).
4. Iniciar sesión como administrador; en **Configuración** fijar nombre, ubicación y zona horaria.
5. En **Computadoras**, crear la primera y activarla desde la PC de recepción; checar con un empleado de prueba y comprobar que la hora mostrada es la de la zona de la empresa.
6. En **Auditoría** deben aparecer el alta de la computadora y la checada.
7. Esperar 5 minutos y confirmar en el panel que la «última evaluación» del cierre diario es reciente (cron activo).
8. Ejecutar `php artisan db:backup --verify` una vez a mano (ver [respaldos](respaldos-y-restauracion.md)).

## 7. Actualizar a una versión nueva

1. Respaldo previo: `php artisan db:backup --verify`.
2. Fuera del horario de checadas, `php artisan down --retry=60`. Durante el mantenimiento el reloj **no registra**: avise al personal y no actualice en horas de entrada o salida; si alguien no pudo checar, se corrige después con una corrección con motivo.
3. Subir el código nuevo y `composer install --no-dev --optimize-autoloader` si cambió `composer.lock`.
4. `php artisan migrate --force`, luego `config:cache`, `route:cache`, `view:cache`.
5. `php artisan up` y `php artisan checaturno:preflight`.

**Reversión:** las migraciones son reversibles (`php artisan migrate:rollback --step=1`) siempre que no se hayan escrito datos en columnas nuevas; ante la duda, restaure el respaldo previo y suba el código anterior. Una checada jamás se borra en ninguno de los dos caminos: lo registrado antes de la actualización permanece.

## 8. Qué no hacer

- No ejecutar `migrate:fresh`, `migrate:refresh` ni `db:wipe` en producción: destruyen checadas.
- No dejar `APP_DEBUG=true`: muestra rutas, consultas y variables en el navegador.
- No compartir el `.env` ni la `APP_KEY`; no pegarlos en chats, correos ni tickets.
- No apuntar el dominio a la carpeta del proyecto en lugar de `public/`.
