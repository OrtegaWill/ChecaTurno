# Despliegue en HostGator (cPanel)

**Estado:** Propuesto · **Fase:** 8 · **Depende de:** D-1 (plan de hosting) y la lista H1 a H12 de la [arquitectura](../02-arquitectura/arquitectura-inicial.md#7-validación-de-capacidades-del-hosting)

Esta guía reemplaza para HostGator a la de [Hostinger](despliegue-hostinger.md) (los pasos de la aplicación son los mismos; cambia el panel). **No se ha ejecutado contra un servidor real** y no se conoce el plan exacto contratado: HostGator ofrece planes compartidos, VPS y dedicados, y los nombres de las pantallas de cPanel cambian un poco entre planes. Donde haya duda, la guía lo dice y da una alternativa.

Escrita para alguien que no es técnico: cada paso dice **dónde hacer clic**, **qué escribir** y **qué debe aparecer**. Si algo no coincide, vaya a la sección 14.

---

## 0. Resumen en 15 pasos

1. Confirmar el plan: PHP 8.3, SSH, cron (sección 1).
2. Elegir PHP 8.3 y activar extensiones (sección 2).
3. Activar HTTPS (sección 3).
4. Crear la base de datos MySQL y su usuario (sección 4).
5. Preparar el paquete en su computadora (sección 5).
6. Subir el paquete al servidor (sección 6).
7. Hacer que el dominio apunte a `public/` (sección 7).
8. Crear el archivo `.env` (sección 8).
9. Instalar: clave, migraciones, datos iniciales, administrador (sección 9).
10. Programar el cron (sección 10).
11. Configurar correo (sección 11).
12. Ejecutar `php artisan checaturno:preflight` (sección 12).
13. Verificar y activar la primera PC (sección 13).
14. Programar y **probar** los respaldos ([respaldos](respaldos-y-restauracion.md)).
15. Guardar la clave, las contraseñas y el procedimiento de actualización (sección 15).

---

## 1. Antes de empezar: qué necesita y cómo confirmarlo

### Datos que debe tener a la mano

| Qué | Dónde se consigue |
|---|---|
| Correo y contraseña de **cPanel** (no es lo mismo que la cuenta de cliente de HostGator) | Correo de bienvenida de HostGator, o Portal del cliente → Hosting → *Administrar* → *cPanel* |
| El dominio o subdominio que usará (ejemplo `reloj.sudominio.mx`) | Su decisión; se recomienda un **subdominio** dedicado |
| Una computadora con Windows, Mac o Linux para preparar el paquete | La suya |

### Requisitos mínimos

| # | Requisito | Cómo comprobarlo en HostGator | Si no se cumple |
|---|---|---|---|
| H1 | **PHP 8.3 o superior** | cPanel → *Seleccionar versión de PHP* (o *MultiPHP Manager*) | Ver «Sin PHP 8.3» abajo |
| H2 | Extensiones PHP (lista en sección 2) | misma pantalla | Se activan ahí con una casilla; si falta alguna, pedir a soporte |
| H3 | **Acceso SSH** (terminal) | cPanel → *Terminal*, o *Acceso SSH*. En algunos planes compartidos hay que **solicitarlo a soporte** | Ver «Sin SSH» abajo |
| H4 | **Cron** cada minuto | cPanel → *Tareas Cron* | Usar la frecuencia mínima que permita (sección 10) |
| H5 | MySQL 8 o MariaDB 10.5+ | cPanel → *Bases de datos MySQL®*; la versión aparece en phpMyAdmin (pantalla de inicio) | Pedir a soporte que confirme la versión |
| H7 | **HTTPS** | cPanel → *SSL/TLS Status* (AutoSSL) | Es bloqueante: sin HTTPS no se activa el reloj |
| H8 | `memory_limit` ≥ 256M, `max_execution_time` ≥ 60 | cPanel → *Seleccionar versión de PHP* → *Opciones* | Se cambian en esa misma pantalla |

> **Pregunta de una vez a soporte de HostGator (chat o teléfono):** «Mi plan, ¿ofrece PHP 8.3, acceso SSH, Composer, cron cada minuto y permite cambiar el directorio raíz de un subdominio? ¿Cuál es la versión de MySQL/MariaDB?». Apunte la respuesta; es la información que falta de D-1.

### Si el plan no cumple

- **Sin PHP 8.3 (solo 8.2 o menos):** el proyecto declara `"php": "^8.3"` y Laravel 13. Opciones, de mejor a peor: (1) subir de plan o pasar a VPS; (2) pedir a soporte que habiliten 8.3 (casi siempre ya existe); (3) bajar el proyecto a Laravel 12, lo cual **es un cambio de código** (ADR/D-1) y debe hacerse en un PR aparte, no en el servidor. No edite `composer.json` a mano en producción.
- **Sin SSH:** es posible, pero más incómodo. Todo se prepara en su computadora (incluida la carpeta `vendor/`) y se sube comprimido; los comandos de `artisan` de la sección 9 se ejecutan **temporalmente desde una tarea cron** (explicado en 9.4). Es la alternativa de último recurso porque cada actualización exigirá subir `vendor/` de nuevo.
- **Sin cron cada minuto:** se puede con 5 o 15 minutos; el cierre diario se recupera hasta 14 días atrás y el panel avisa si no corre (ver sección 10).
- **Sin HTTPS gratuito:** instale un certificado (Let's Encrypt desde cPanel o uno comprado). No continúe sin él.

---

## 2. Elegir PHP 8.3 y activar extensiones

1. Entre a cPanel → busque **Seleccionar versión de PHP** (PHP Selector).
   - Si en su plan se llama **MultiPHP Manager**: marque el dominio/subdominio, elija `PHP 8.3` (aparece como `ea-php83`) y pulse *Aplicar*. Las extensiones se activan entonces en *MultiPHP INI Editor* o pidiéndolas a soporte.
2. Elija **8.3** (o superior) en la lista y pulse *Establecer como actual*.
3. En la pestaña **Extensiones** marque (si no están ya marcadas):

   `mbstring`, `openssl`, `pdo_mysql` (o `mysqlnd`/`nd_pdo_mysql`), `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `bcmath`, `curl`, `zip`, `gd`, `intl`.

4. En **Opciones** fije: `memory_limit = 256M` (o más), `max_execution_time = 60` (o más), `upload_max_filesize = 8M`.
5. **Importante:** la versión de PHP del *sitio web* y la de la *terminal/cron* pueden ser distintas. Más adelante se comprueba con `php -v` (sección 9) y en el cron se indica el PHP completo (sección 10).

Para confirmar, cuando tenga la terminal: `php -v` debe decir `PHP 8.3.x`, y `php -m` debe listar las extensiones.

---

## 3. Activar HTTPS

1. cPanel → **SSL/TLS Status**.
2. Marque el dominio/subdominio y pulse **Run AutoSSL**. En unos minutos aparece un candado verde.
3. Fuerce HTTPS: se hace en el `.htaccess` de la sección 7.3 (redirección), o en cPanel → *Dominios* → «Forzar redirección HTTPS» si su versión lo ofrece.

> Si el subdominio es nuevo, AutoSSL puede tardar hasta una hora. Crear el subdominio y esperar el certificado antes de seguir ahorra problemas.

---

## 4. Crear la base de datos

1. cPanel → **Bases de datos MySQL®**.
2. *Crear nueva base de datos*: nombre `checaturno`. HostGator le antepone su usuario, por ejemplo `miusuario_checaturno`. **Anote el nombre completo.**
3. *Agregar nuevo usuario*: nombre `ct`, contraseña larga generada (use el botón *Generador de contraseñas* y guárdela en su gestor de contraseñas). Queda como `miusuario_ct`.
4. *Agregar usuario a la base de datos*: seleccione usuario y base, pulse *Agregar*, marque **TODOS LOS PRIVILEGIOS** y guarde.
5. Anote: **host** (casi siempre `localhost`), **puerto** `3306`, base, usuario y contraseña.
6. Compruebe en **phpMyAdmin** que entra y ve la base vacía; en la pantalla de inicio verá la versión (MySQL 8 o MariaDB 10.5+).

> No use la contraseña de cPanel como contraseña de la base. Si usa caracteres como `#`, `$` o `"` en la contraseña, en el `.env` se escribe entre comillas dobles; lo más simple es generar una sin símbolos raros.

---

## 5. Preparar el paquete en su computadora

El hosting compartido normalmente **no tiene Node**, así que los estilos y scripts (`public/build/`) se compilan **en su computadora** y se suben ya hechos. Necesita instalado: PHP 8.3, Composer, Node 20+ y Git.

```bash
git clone https://github.com/ortegawill/checaturno.git
cd checaturno
git checkout main

composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

Compruebe que existe `public/build/manifest.json` (en Vite recientes puede estar en `public/build/.vite/manifest.json`). Si no existe, el sitio dará «Unable to locate file in Vite manifest».

Después arme el archivo a subir (zip) **sin**: `.env`, `.git/`, `node_modules/`, `tests/`.

Con SSH (recomendado): puede omitir `vendor/` y compilarlo en el servidor (sección 6, opción A). **Sin SSH**: incluya `vendor/` en el zip (puede pesar 50 MB o más).

---

## 6. Subir el código al servidor

La aplicación se instala **fuera** de la carpeta pública. Ejemplo de estructura final (reemplace `USUARIO` por su usuario de cPanel):

```
/home/USUARIO/checaturno/          ← aplicación completa (app, vendor, storage, .env …)
/home/USUARIO/checaturno/public/   ← lo único que debe ser visible en internet
```

### Opción A: con SSH y Git (recomendada)

1. Entre por SSH (cPanel → *Terminal*, o desde su computadora `ssh USUARIO@su-servidor -p PUERTO`; host y puerto los da HostGator en *Acceso SSH*).
2. Compruebe PHP y Composer:
   ```bash
   php -v          # debe decir 8.3.x; si dice otra, ver sección 14
   composer -V     # si dice "command not found", ver nota abajo
   ```
   *Si no hay Composer:* `cd ~ && curl -sS https://getcomposer.org/installer | php` crea `composer.phar`; use `php composer.phar …` en lugar de `composer …`.
3. Clone el repositorio (el repo es privado: use un *token de acceso personal* de GitHub de solo lectura o una *deploy key*; nunca su contraseña):
   ```bash
   cd ~
   git clone https://github.com/ortegawill/checaturno.git checaturno
   cd checaturno && git checkout main
   composer install --no-dev --optimize-autoloader
   ```
4. `public/build/` **no está en Git**: súbalo desde su computadora (sección 5) con el Administrador de archivos o SFTP, a `/home/USUARIO/checaturno/public/build/`.

### Opción B: con zip (sin Git o sin SSH)

1. cPanel → **Administrador de archivos** → *Cargar* el zip a `/home/USUARIO/`.
2. Clic derecho → *Extract* en `/home/USUARIO/checaturno/`. Verifique que dentro estén `app/`, `artisan`, `public/`, etc. (y no una carpeta extra repetida).
3. Si el zip no incluyó `vendor/` y tiene SSH, ejecute `composer install --no-dev --optimize-autoloader`.

### Permisos

```bash
cd ~/checaturno
chmod -R u+rwX storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 755 {} \;
```

(En el Administrador de archivos: carpetas `755`, archivos `644`; `.env` `600`.)

---

## 7. Apuntar el dominio a `public/`

Es la parte más delicada: **el dominio debe mostrar solo el contenido de `public/`**, nunca la carpeta del proyecto. Elija la variante que su plan permita, en este orden de preferencia.

### 7.1 Subdominio con raíz propia (recomendada)

1. cPanel → **Dominios** (o *Subdominios* en versiones antiguas) → *Crear un nuevo dominio*.
2. Escriba `reloj.sudominio.mx`. **Desmarque** «Compartir raíz de documentos con…» si aparece.
3. En *Raíz de documentos* escriba `checaturno/public` (ruta relativa a `/home/USUARIO/`).
4. Guarde. Debe quedar `/home/USUARIO/checaturno/public`.
5. Si el subdominio ya existía: *Dominios* → *Administrar* junto al subdominio → *Raíz de documentos* → cambiar a `checaturno/public`.

### 7.2 Dominio principal (carpeta `public_html`) cuando no se puede cambiar la raíz

El dominio principal de la cuenta suele estar fijado a `/home/USUARIO/public_html`. Si **no** quiere usar subdominio:

1. Si `public_html` está vacío o solo tiene el índice por defecto, renómbrelo (`public_html_viejo`) y cree un enlace simbólico (requiere SSH):
   ```bash
   cd ~
   mv public_html public_html_viejo
   ln -s ~/checaturno/public public_html
   ```
2. Sin SSH ni enlace simbólico, **no** copie el contenido de `public/` a `public_html` con el código en otro lado sin editar rutas: cree además `index.php` y ajuste las dos rutas `__DIR__.'/../…'` para que apunten a `/home/USUARIO/checaturno/`. Es la peor opción (se pierde cada vez que se actualice `public/`); use mejor un subdominio.
3. Si en `public_html` ya hay otro sitio (por ejemplo WordPress), **no** lo reemplace: use un subdominio (7.1).

### 7.3 Redirección a HTTPS

Al **inicio** de `public/.htaccess` (antes de `<IfModule mod_rewrite.c>`), agregue:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTPS} off
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
</IfModule>
```

> Ojo: este archivo forma parte del repositorio. Si lo edita en el servidor, un `git pull` posterior puede chocar. Alternativa sin tocar el código: el interruptor «Forzar HTTPS» de cPanel → *Dominios*.

### 7.4 Comprobar que lo privado no se ve

Con la aplicación ya subida, abra en el navegador, y todas estas direcciones deben dar **404 o 403** (nunca contenido):

- `https://reloj.sudominio.mx/.env`
- `https://reloj.sudominio.mx/storage/logs/laravel.log`
- `https://reloj.sudominio.mx/vendor/autoload.php`
- `https://reloj.sudominio.mx/artisan`

Si alguna muestra contenido, la raíz **no** es `public/`: **detenga todo** y corrija esta sección antes de crear el `.env`.

---

## 8. Crear el archivo `.env`

En `/home/USUARIO/checaturno/` copie `.env.example` a `.env` (Administrador de archivos → *Copy*, o `cp .env.example .env`) y edite con el editor de cPanel o `nano .env`. Fije:

```ini
APP_NAME=ChecaTurno
APP_ENV=production
APP_DEBUG=false
APP_URL=https://reloj.sudominio.mx
APP_KEY=                      # se genera en la sección 9

LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=miusuario_checaturno
DB_USERNAME=miusuario_ct
DB_PASSWORD="la-contraseña-de-la-base"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database

TRUSTED_PROXIES=*
```

Reglas:

- `APP_DEBUG=false` siempre. Con `true` se muestran rutas, consultas y variables a cualquiera.
- `.env` con permisos `600`. **Nunca** se sube a Git, se envía por correo ni se pega en chats o tickets.
- **TRUSTED_PROXIES (H12):** `*` funciona de inicio. Si HostGator confirma las IP de su proxy/balanceador (pregunte a soporte), póngalas separadas por comas (`TRUSTED_PROXIES=203.0.113.10,203.0.113.11`) para que nadie pueda falsificar su IP en la auditoría. Si no hay proxy delante, deje `*` (ver S-1 en [pruebas finales](pruebas-finales.md)). Para comprobar qué IP ve la aplicación, después de entrar fíjese en la IP registrada en **Auditoría**: debe ser la de su conexión, no una interna del hosting.
- `app.timezone` queda en `UTC`; **no lo cambie**. La zona de la empresa (`America/Mexico_City`) se fija luego en **Configuración** dentro de la aplicación.
- Si cambia el `.env` después de ejecutar `config:cache`, debe volver a ejecutar `php artisan config:cache`.

---

## 9. Primera instalación (comandos)

Todos desde `~/checaturno`. Si algún comando da error, **no continúe**: vaya a la sección 14.

### 9.1 Clave de la aplicación

```bash
php artisan key:generate --force
```

Escribe `APP_KEY=base64:…` en el `.env`. **Cópiela a su gestor de contraseñas**: cifra las sesiones y los enlaces de restablecimiento. No se cambia una vez en operación (perderla no daña las checadas, pero cierra todas las sesiones).

### 9.2 Base de datos y datos iniciales

```bash
php artisan migrate --force
php artisan db:seed --force
```

`db:seed` crea roles, ajustes, departamento inicial y tipos de incidencia; es idempotente (se puede repetir sin duplicar). **Nunca** use `migrate:fresh`, `migrate:refresh` ni `db:wipe` en producción: borran checadas.

### 9.3 Administrador inicial

```bash
php artisan checaturno:create-admin
```

Pide nombre, correo y contraseña (mínimo 10 caracteres). No hay credenciales por defecto. Use un correo real al que tenga acceso.

### 9.4 Alternativa sin SSH: ejecutar comandos desde cron

Sin terminal, los comandos se ejecutan uno por uno con una tarea cron temporal:

1. cPanel → **Tareas Cron** → *Agregar nueva tarea cron* → elija «una vez por minuto» (o la hora siguiente).
2. Comando (cambie `USUARIO`; el PHP puede variar, ver 10.1):
   ```
   cd /home/USUARIO/checaturno && /usr/local/bin/php artisan migrate --force > /home/USUARIO/salida-cron.txt 2>&1
   ```
3. Espere 1–2 minutos, lea `salida-cron.txt` con el Administrador de archivos, **borre la tarea** y **borre el archivo de salida** (puede contener texto sensible).
4. Repita con `db:seed --force` y con `checaturno:create-admin --name="Nombre" --email="correo@dominio.mx" --password="..."`. La contraseña queda en el historial del cron mientras exista la tarea: bórrela de inmediato y cámbiela después de entrar.
5. `key:generate`: es más fácil generar la clave en su computadora (`php artisan key:generate --show`) y pegarla en el `.env`.

### 9.5 Cachés, permisos y enlace de almacenamiento

```bash
chmod -R u+rwX storage bootstrap/cache
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

`php artisan storage:link` **no es necesario**: hoy ChecaTurno no publica archivos.

---

## 10. El cron del programador de tareas (H4)

Un solo cron hace todo: cierre diario de asistencia (cada minuto, idempotente), comprobación de hora (3:00) y respaldo de la base (2:30).

### 10.1 Encontrar la ruta correcta de PHP

El cron **no** usa necesariamente la versión de PHP del sitio. Por SSH ejecute:

```bash
which php && php -v
ls /opt/cpanel | grep ea-php   # ejemplo: ea-php83
```

Rutas habituales en HostGator con cPanel (use la que dé PHP 8.3 en `-v`):

- `/usr/local/bin/php` (si el selector de PHP está en 8.3)
- `/opt/cpanel/ea-php83/root/usr/bin/php`

### 10.2 Crear la tarea

cPanel → **Tareas Cron** → *Agregar nueva tarea cron*:

- Configuración común: **Una vez por minuto (`* * * * *`)**.
- Comando:
  ```
  cd /home/USUARIO/checaturno && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
  ```

Si HostGator no permite cada minuto, use la frecuencia mínima (por ejemplo `*/5 * * * *`). El cierre diario se recupera hasta 14 días atrás (RF-ASI-05) y el panel avisa cuando no se ejecuta en más de 36 horas.

Verifique: espere 5 minutos y en el panel del administrador la «última evaluación» del cierre diario debe ser reciente.

---

## 11. Correo (H9)

Se usa para la recuperación de contraseña.

1. cPanel → **Cuentas de correo** → crear `no-responder@sudominio.mx` con contraseña propia.
2. En *Conectar dispositivos* / «Configuración manual» anote el servidor SMTP (casi siempre `mail.sudominio.mx`), puerto `465` (SSL) o `587`.
3. En `.env`:
   ```ini
   MAIL_MAILER=smtp
   MAIL_HOST=mail.sudominio.mx
   MAIL_PORT=465
   MAIL_SCHEME=smtps
   MAIL_USERNAME=no-responder@sudominio.mx
   MAIL_PASSWORD="contraseña-del-buzón"
   MAIL_FROM_ADDRESS=no-responder@sudominio.mx
   MAIL_FROM_NAME="${APP_NAME}"
   ```
   (Para el puerto `587` con STARTTLS deje `MAIL_SCHEME=null`.)
4. `php artisan config:cache`, y pruebe «¿Olvidó su contraseña?» con un usuario de prueba. Revise también la carpeta de spam.

Si el correo falla, el administrador puede restablecer contraseñas manualmente: no bloquea la puesta en marcha. Con `MAIL_MAILER=log` los correos solo se escriben en el log, que **no** debe usarse en producción con datos reales.

---

## 12. Comprobación automática: `checaturno:preflight`

```bash
php artisan checaturno:preflight
```

Debe terminar **sin ninguna `[FALLA]`**. Los `[AVISO]` se revisan uno a uno (por ejemplo, el cron aparece como aviso hasta que corre por primera vez; repita el comando 5 minutos después). Una `[FALLA]` bloquea la liberación: la sección 14 cubre las más comunes.

---

## 13. Verificación después de publicar

1. `php artisan checaturno:preflight` sin fallas.
2. `https://reloj.sudominio.mx/entrar` carga con candado y sin avisos de contenido mixto.
3. Las direcciones de la sección 7.4 dan 404 o 403.
4. Entre como administrador. En **Configuración** fije nombre, ubicación y **zona horaria** (`America/Mexico_City`).
5. **Primera PC autorizada:** en **Computadoras** → *Nueva*, nombre «Recepción»; se genera un código de activación de un solo uso con vigencia corta. En la PC de recepción abra `https://reloj.sudominio.mx/reloj/activar` y escriba el código. Debe quedar **Activa**. Con un empleado de prueba, registre una checada y confirme que la hora mostrada es la de la zona de la empresa.
6. En **Auditoría** deben aparecer el alta de la computadora y la checada.
7. Espere 5 minutos y confirme en el panel que el cierre diario tiene evaluación reciente (cron activo).
8. Ejecute a mano `php artisan db:backup --verify` y siga el procedimiento de [respaldos y restauración](respaldos-y-restauracion.md); la **prueba de restauración** es obligatoria antes de operar.

---

## 14. Solución de problemas comunes

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| Pantalla en blanco o «500 Internal Server Error» | Permisos, `.env` ausente o PHP viejo | Ver `storage/logs/laravel-AAAA-MM-DD.log`; `chmod -R u+rwX storage bootstrap/cache`; confirmar PHP 8.3 |
| «Your Composer dependencies require a PHP version >= 8.3» | El sitio o la terminal usa PHP más viejo | cPanel → Seleccionar versión de PHP → 8.3; en terminal use la ruta completa (`/opt/cpanel/ea-php83/root/usr/bin/php`) |
| `php -v` en terminal dice 8.1 aunque el sitio tenga 8.3 | La terminal usa el PHP por defecto del servidor | Use la ruta completa de PHP 8.3 para `artisan` y `composer`: `/opt/cpanel/ea-php83/root/usr/bin/php artisan …`, o añada un `alias php=` en `~/.bashrc` |
| «No application encryption key has been specified» | Falta `APP_KEY` o se editó el `.env` con la caché activa | `php artisan key:generate --force` y `php artisan config:cache` |
| «Unable to locate file in Vite manifest» | Falta `public/build/` | Compilar en su computadora (sección 5) y subir `public/build/` |
| «SQLSTATE[HY000] [1045] Access denied» | Usuario/contraseña de BD mal escritos, o usuario no agregado a la base | Revisar el `.env` (nombre completo con prefijo `miusuario_`); repetir el paso 4.4 |
| «SQLSTATE[HY000] [2002]» | `DB_HOST` incorrecto | Usar `localhost`; si no, el host que muestre cPanel |
| Página sin estilos o enlaces con `http://` | `APP_URL` incorrecto o HTTPS sin forzar | `APP_URL=https://…`, `php artisan config:cache`, redirección de 7.3 |
| «419 Page Expired» al iniciar sesión | Cookie `Secure` sin HTTPS, `APP_URL` distinto del dominio real, o caché de config vieja | Entrar por `https`, revisar `APP_URL` y `SESSION_SECURE_COOKIE` |
| 404 en todas las rutas salvo la inicial | La raíz no es `public/` o falta `mod_rewrite`/`.htaccess` | Revisar sección 7 y que exista `public/.htaccess` |
| Se ven `.env` o `vendor/` en el navegador | **Grave:** la raíz es la carpeta del proyecto | Corregir 7.1/7.2 de inmediato; si estuvo expuesto, cambiar contraseña de la BD, regenerar `APP_KEY` y avisar |
| El cierre diario no corre / aviso del panel | Cron mal escrito o PHP equivocado en el cron | Revisar sección 10; probar el comando por SSH sin `>> /dev/null` |
| `db:backup` falla: «No se encontró mysqldump» | El hosting no lo expone al PHP | Use el respaldo del plan (cPanel → Respaldo) y un volcado desde phpMyAdmin (Exportar → Personalizado) |
| «proc_open() has been disabled» en el respaldo | El hosting desactivó `proc_open` | Igual que arriba, y pida a soporte que lo habiliten |
| Error de memoria en reportes grandes | `memory_limit` bajo | Subirlo a 256M o 512M (sección 2) |
| Las horas aparecen desfasadas | Zona horaria sin configurar | Configuración → zona horaria (`America/Mexico_City`); no cambiar `app.timezone` |
| «The stream or file could not be opened» en `laravel.log` | Permisos de `storage/` | `chmod -R u+rwX storage` y dueño correcto |

Para cualquier error, el primer lugar a mirar es el log más reciente en `storage/logs/`. Si lo comparte, **revíselo antes**: no debe contener contraseñas ni datos de empleados (y no se pega en chats públicos).

---

## 15. Actualizar a una versión nueva

1. **Respaldo previo:** `php artisan db:backup --verify`; y guarde una copia fuera del servidor.
2. Elija un momento **fuera de las horas de entrada y salida**: durante el mantenimiento el reloj **no registra**. Avise al personal; lo que no se pudo checar se corrige después con una corrección con motivo.
3. `php artisan down --retry=60`
4. Código nuevo:
   ```bash
   cd ~/checaturno
   git fetch origin && git checkout main && git pull --ff-only
   composer install --no-dev --optimize-autoloader
   ```
   Suba `public/build/` nuevo desde su computadora (`npm run build`) si cambiaron estilos o scripts. Sin Git, suba el zip nuevo sobre la carpeta **sin** reemplazar `.env` ni `storage/`.
5. `php artisan migrate --force`
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
7. `php artisan up` y `php artisan checaturno:preflight`.

### Reversión (si algo sale mal)

- Solo código con errores, sin cambios de base: regrese a la versión anterior (`git checkout <commit-anterior>`, `composer install --no-dev --optimize-autoloader`, recompilar cachés, `php artisan up`).
- Migración que falló: `php artisan migrate:rollback --step=1` si no se escribieron datos en columnas nuevas.
- Ante la duda: `php artisan down`, restaurar el respaldo previo **en una base vacía de prueba primero** ([respaldos](respaldos-y-restauracion.md) §2), y solo después en producción; suba el código anterior. Una checada jamás se borra en ninguno de los caminos: lo registrado antes de la actualización permanece.

---

## 16. Qué no hacer

- No ejecutar `migrate:fresh`, `migrate:refresh` ni `db:wipe` en producción.
- No dejar `APP_DEBUG=true`.
- No compartir ni pegar en chats, correos o tickets el `.env`, la `APP_KEY` ni contraseñas de base de datos.
- No apuntar el dominio a la carpeta del proyecto en lugar de `public/`.
- No editar `vendor/` ni código en el servidor: los cambios se hacen en el repositorio y se despliegan.
- No activar el reloj sin HTTPS.

---

## 17. Lista de datos que quedan por confirmar con HostGator (D-1)

Cuando tenga las respuestas, se registran en `docs/02-arquitectura/hosting-resultados.md`:

| Pregunta | Respuesta |
|---|---|
| Tipo de plan (compartido, VPS, dedicado) y nombre | |
| ¿PHP 8.3 disponible? | |
| ¿SSH disponible o hay que solicitarlo? | |
| ¿Composer instalado? | |
| ¿Cron cada minuto? | |
| ¿Se puede cambiar la raíz de un subdominio? | |
| Versión de MySQL / MariaDB | |
| ¿`mysqldump` y `proc_open` disponibles para PHP? | |
| IP de proxy a poner en `TRUSTED_PROXIES` (o «no hay proxy») | |
| Ubicación y frecuencia de los respaldos automáticos del plan (H10) | |
