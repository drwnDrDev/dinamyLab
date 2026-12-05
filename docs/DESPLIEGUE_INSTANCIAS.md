# Despliegue por instancia (cPanel + Git)

Runbook operativo. Cada cliente tiene **una instancia completa**: su propio
directorio, su `.env`, su base de datos y su `storage/`. El código es el mismo
repositorio y el mismo tag para todas las instancias.

Diseño de referencia: `docs/superpowers/specs/2026-10-30-multitenant-design.md`.

---

## 0. Antes de empezar

### Decisión pendiente: `vendor/`

El repositorio **no versiona `vendor/`** (commit `041d1fa4`). En cPanel eso solo
funciona si el deploy puede ejecutar Composer. Hay que resolver el **spike S0**
(C-04 en `CHECKLIST_DEUDA_TECNICA.md`). Está pendiente de definir con el
responsable backend.

**Recomendación: opción A.** Es probable que funcione: `.cpanel.yml` ya ejecuta
`php artisan …` en cada deploy, así que el servidor tiene PHP CLI.

- **Opción A (preferida)**: el servidor tiene PHP CLI y Composer funciona.
  Versionar `composer.phar` y agregar como **primera** tarea de `.cpanel.yml`:

  ```yaml
  - php composer.phar install --no-dev --optimize-autoloader --no-interaction
  ```

  Ventajas: nadie sube `vendor/` a mano, el servidor instala exactamente lo que
  fija `composer.lock`, el historial de git sigue limpio (`vendor/` pesa ~128 MB
  y miles de archivos) y las dependencias de desarrollo (Pest, Collision…) no
  llegan a producción. En hosting compartido, si Composer falla por memoria:
  `php -d memory_limit=-1 composer.phar install …`.

- **Opción B (solo si el servidor no puede ejecutar Composer)**: versionar
  `vendor/`, pero **no en `main` ni en las ramas de desarrollo**. Usar una rama
  aparte (p. ej. `deploy`) que genere GitHub Actions con
  `composer install --no-dev --optimize-autoloader` y `npm run build`, y que sea
  la que cPanel descarga. Así no se sube nada a mano y `main` no se llena de
  `vendor/`. Revertir `041d1fa4` (volver a versionar `vendor/` en `main`) queda
  como último recurso.

> **Nunca** hacer commit del `vendor/` de una máquina de desarrollo: tiene las
> dependencias de desarrollo y no necesariamente coincide con `composer.lock`.
> El intento del 2026-11-01 (respaldado en el tag `archive/maloca-2026-11-01`)
> agregó más de 7.000 archivos al repositorio.

Comprobación rápida en cPanel → *Terminal* (o por SSH):

```bash
php -v
composer -V              # o: php composer.phar -V
```

Anotar la versión de PHP. `composer.json` exige `^8.5`; si el host no la ofrece,
bajarla a `^8.3` (Laravel 13 lo soporta).

### Rutas del despliegue

```
/home/USUARIO/apps/<cliente>/          ← clone del repo (raíz de la app)
/home/USUARIO/apps/<cliente>/public/   ← document root del dominio
```

El clone **es** el directorio de la aplicación: no se copia a otro sitio. Así
`vendor/` y `storage/` no se duplican en cada deploy.

---

## 1. Preparación de una instancia nueva

Ejecutar una sola vez por cliente.

1. **Base de datos.** En cPanel → *MySQL Databases*: crear la BD y un usuario con
   todos los privilegios solo sobre esa BD. Anotar nombre, usuario y contraseña.

2. **Dominio.** Crear el addon domain o subdominio con document root en
   `/home/USUARIO/apps/<cliente>/public`. Activar AutoSSL.

3. **Clone.** En cPanel → *Git Version Control* → *Create*: clonar el repositorio
   en `/home/USUARIO/apps/<cliente>` y seleccionar el tag a desplegar.

4. **`.env`.** Copiar `.env.example` a `.env` y completar:

   | Variable | Valor |
   |---|---|
   | `APP_NAME` | Nombre comercial del cliente |
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | `https://<dominio>` |
   | `APP_INSTANCE` | Nombre corto del cliente (ej. `biotek`) |
   | `APP_HOSTS` | Dominios de esa instancia, separados por comas |
   | `SESSION_DOMAIN` | **vacío** (cookie host-only) |
   | `SESSION_COOKIE` | `<instancia>_session` |
   | `DB_*` | Los de su propia BD |
   | `CLIENTE_*` | Razón social, NIT, sede, código de prestador, admin (email, contraseña y documento) |

   > `APP_INSTANCE`, `APP_HOSTS` y `SESSION_COOKIE` son lo que impide que una
   > instancia atienda el dominio de la otra. Si `SESSION_DOMAIN` lleva un punto
   > inicial (`.dominio.com`), la cookie se comparte entre clientes.

5. **Clave y almacenamiento.**

   ```bash
   php artisan key:generate
   php artisan storage:link
   ```

6. **Verificar la configuración.**

   ```bash
   php artisan instancia:verificar
   ```

   Debe salir con código 0. Si falla, **no continuar**: revisar el `.env`.

7. **Catálogos.**

   ```bash
   php artisan db:seed --class=CatalogoBaseSeeder --force
   php artisan db:seed --class=ClienteSeeder --force
   ```

   `CatalogoBaseSeeder` siembra el catálogo común (países, municipios, CUPS,
   exámenes, roles). Tarda unos **30–60 segundos**; si el host corta por tiempo
   de ejecución, subir `max_execution_time` temporalmente.

   `ClienteSeeder` crea la empresa, su sede, el usuario admin y su `Empleado`
   (con la sede asignada) a partir de las variables `CLIENTE_*`. Es idempotente.
   Sin ese `Empleado` el admin inicia sesión pero `/dashboard` falla.

   Orden obligatorio: `CatalogoBaseSeeder` antes que `ClienteSeeder` (el empleado
   necesita el tipo de documento `CC` del catálogo).

   > No ejecutar `db:seed` sin `--class`: `DatabaseSeeder` siembra datos de
   > demostración (Biotek y San Pablo), no datos de producción.

8. **Cron.** En cPanel → *Cron Jobs*, con la ruta absoluta de la instancia:

   | Tarea | Frecuencia | Comando |
   |---|---|---|
   | Cola | cada minuto | `cd ~/apps/<cliente> && php artisan queue:work --stop-when-empty --max-time=50` |
   | Scheduler (incluye backup) | cada minuto | `cd ~/apps/<cliente> && php artisan schedule:run >> storage/logs/scheduler.log 2>&1` |

   La tarea de cola solo hace falta si `QUEUE_CONNECTION` no es `sync`.
   El backup se ejecuta diariamente a las **02:00 de Bogotá**, conserva **14 días**
   y usa las credenciales de Laravel. No dejar activo un cron adicional de
   `mysqldump`. Rutas absolutas, configuración, copia manual y restauración en
   [BACKUPS_BD.md](./BACKUPS_BD.md).

9. **Verificación final.** `/up` → 200, `/login` → 200, login del admin →
   `/dashboard`, y acceder por el dominio del **otro** cliente → **503**.

---

## 2. Desplegar una versión

1. Crear el tag en el repositorio y hacer push:

   ```bash
   git tag v1.5.0
   git push origin v1.5.0
   ```

2. En cPanel → *Git Version Control* → `<cliente>` → *Deploy HEAD Commit*.
   Las tareas de `.cpanel.yml` reconstruyen las cachés.

3. Si el tag trae migraciones, ejecutarlas **a mano** (ver §3).

4. Verificar: `/up`, `/login` y un listado con datos reales.

5. Repetir en la segunda instancia **solo después** de verificar la primera.

> **Nunca** configurar el webhook de auto-deploy en las dos instancias a la vez:
> un commit roto llegaría a los dos clientes en el mismo segundo.

---

## 3. Migraciones

Son un paso **manual y explícito**, nunca parte del deploy automático.
Se pueden aplicar desde el panel de administración o, cuando exista acceso,
desde terminal.

### Hosting compartido sin consola

1. Sincronizar por completo el código y los archivos compilados de `public/build`.
   Se generan antes de subir la versión; no hace falta instalar Node en el hosting.
2. Si las rutas nuevas no aparecen, abrir el **Administrador de archivos de cPanel**
   y retirar únicamente `bootstrap/cache/routes-v7.php` (si existe). Es una caché
   regenerable. No borrar `packages.php`, `services.php`, el directorio completo
   ni archivos de datos de `storage`. Si se configuró `APP_ROUTES_CACHE`, usar el
   archivo indicado por esa configuración.
   Si aparece `Route [actualizaciones.index] not defined` en el menú, la vista
   nueva está intentando usar una ruta que la aplicación aún no tiene registrada.
   Confirmar que se sincronizó `routes/web.php` y retirar esa caché de rutas.
   El menú comprueba ahora si existe la ruta y omite el enlace mientras no esté
   disponible, para que el resto de la aplicación siga funcionando. No se
   ejecutan comandos ni migraciones al dibujar el menú.
3. Ingresar como administrador y abrir **Actualizaciones** en el menú, o acceder
   directamente a `/admin/actualizaciones`. `/peploy-test` también lleva al panel
   cuando se abre desde el navegador; con `Accept: application/json` conserva el
   diagnóstico básico.
4. Conservar una copia reciente desde **Copias de seguridad**, el respaldo de
   cPanel o la exportación de phpMyAdmin. El actualizador no requiere ejecutar un
   respaldo y migraciones dentro de una misma petición prolongada.
5. Pulsar **Aplicar actualizaciones**. La preparación solo construye el plan;
   con JavaScript, el navegador envía después un POST por migración, seguido de
   un POST por cada reconstrucción de caché: configuración, rutas y vistas.
   Si el script no carga, el formulario prepara el plan y después muestra
   **Aplicar siguiente paso**. Ese botón ejecuta un solo paso y vuelve al panel.
   **Consultar estado** también funciona como recarga normal de la página.
   No necesita comandos shell, colas ni un cron.
6. Al completar, comprobar el inicio de sesión y los listados habituales. Las
   migraciones aplicadas se reconocen por el registro de Laravel y no se repiten.

El estado inicial se consulta y muestra desde PHP. El módulo del panel se carga
por separado desde `public/js/actualizaciones.js`, con una versión derivada de su
contenido para evitar una copia antigua en caché. Sincronizar también ese archivo;
el panel no depende del paquete React/Vite para consultar o aplicar por formularios.
El estado JSON puede consultarse desde `/admin/actualizaciones/estado` o solicitando
`Accept: application/json` a `/admin/actualizaciones`.

Si el hosting muestra la pantalla antigua con «Consultando el estado…» de forma
permanente, comprobar que recibió la vista actualizada y recargar la página. Si es
necesario, retirar los archivos PHP compilados de `storage/framework/views` desde
el Administrador de archivos, conservando la carpeta y sus permisos. No borrar
archivos de `storage/app/private/actualizaciones`: contienen el avance y los
bloqueos de seguridad. En producción, `public/hot` no debe existir: apunta al
servidor Vite de desarrollo; retirarlo únicamente del hosting si está presente.

El acceso exige sesión de administrador y los POST usan CSRF. El servidor decide
los archivos y comandos permitidos; el navegador no puede enviar una ruta de
archivo ni un comando Artisan arbitrario. El plan y sus resultados se guardan
con permisos privados en `storage/app/private/actualizaciones`, vinculados a la
conexión de base de datos de esa instancia y excluidos de Git. Un bloqueo de
archivo impide que dos peticiones apliquen pasos simultáneos en la misma instancia.
El panel también funciona si la caché de configuración todavía no incluye su
nuevo archivo de configuración; la reconstruye al final.

Si se pierde una respuesta, usar **Consultar estado** antes de reanudar. Si la
migración quedó registrada, se reconoce como completada. Si se interrumpió o
falló sin quedar registrada, se detiene la secuencia: revisar desde el hosting o
phpMyAdmin si hubo DDL parcial antes de corregir el esquema y su registro. No
borrar `estado.json` para forzar una repetición. Una reconstrucción de caché sí
puede reanudarse desde el panel porque no vuelve a ejecutar las migraciones.

En MySQL/MariaDB, cada migración limita a cinco segundos la espera por bloqueos
solo en su conexión y restaura después los valores anteriores. Eso limita las
esperas de bloqueo, no la duración total de una operación DDL: una migración
pesada todavía puede superar los límites del hosting. La pantalla registra ese
paso para su revisión y no aumenta ilimitadamente el tiempo de ejecución de PHP.

### Cuando hay acceso a terminal

```bash
cd ~/apps/<cliente>
php artisan down
php artisan migrate --force
# Los catálogos se cachean 1 hora. Si el despliegue cambia catálogos por
# seeders o SQL directo (no por la UI), hay que invalidar la caché.
php artisan cache:clear
php artisan config:cache
php artisan up
```

Los seeders de catálogo de §1, paso 7, deben ejecutarse después de `migrate` y
antes del `cache:clear`. El `cache:clear` cubre los cambios de catálogos
aplicados por esos seeders o por SQL directo.

> `CACHE_STORE` debe ser propio de cada instancia. Nunca compartir la misma
> base de datos ni el mismo servidor de caché entre dos clientes.

Ejecutar primero en una instancia, verificar, y luego en la otra.

### Diagnóstico `/peploy-test` y solicitudes bloqueadas

La ruta `/peploy-test` (se conserva esa escritura por compatibilidad) es un
acceso al panel para administradores autenticados. Su respuesta JSON de diagnóstico
indica `estado: web_disponible`, comprueba la presencia del manifest de frontend y
el estado de las cachés de configuración/rutas. El GET no ejecuta Artisan, no
aplica migraciones y no verifica el estado de la base de datos. `/up` sigue siendo la
comprobación pública básica.

La versión anterior de esta ruta borraba cachés y ejecutaba `migrate:status`,
`migrate --pretend --force` y `migrate --force` dentro de una petición HTTP
pública. Esa petición podía ocupar un proceso PHP durante una migración o una
espera de bloqueo en MySQL, sin una respuesta útil para identificar el paso.
Reabrir la página podía iniciar otra ejecución simultánea.

Después de sincronizar este cambio, retirar la definición anterior cacheada con
el Administrador de archivos como se indica arriba, o reconstruir las rutas desde
terminal si está disponible:

```bash
php artisan route:cache
```

Si la petición anterior continúa activa, primero revisar en el hosting los
procesos PHP y, desde una conexión a la base de esa instancia, el estado de las
consultas. No lanzar otra migración mientras siga ejecutándose la anterior.
Una consulta de diagnóstico que no imprime el contenido de las sentencias es:

```sql
SELECT ID, COMMAND, TIME, STATE
FROM information_schema.PROCESSLIST
WHERE DB = DATABASE() AND ID <> CONNECTION_ID();
```

Si aparece una espera de bloqueo de metadatos, identificar la sesión que mantiene
el bloqueo con las herramientas del hosting antes de interrumpir procesos.
Tras una interrupción, comprobar `migrate:status` y el esquema: MySQL puede haber
aplicado parte del DDL aunque la migración no haya quedado registrada.

Con la ejecución anterior resuelta, aplicar las migraciones como paso explícito
en terminal, siguiendo las precauciones de §3 y conservando la salida de cada
paso. La terminal de cPanel o SSH permite ver en cuál se detiene:

```bash
php artisan migrate:status
php artisan migrate --force -v
```

No usar `refresh` ni volver a exponer migraciones en un GET público. Usar los
POST del panel por pasos o la terminal. Si una migración falla, resolverla antes
de continuar con las cachés.

---

## 4. Operación

### Caché de configuración

`config:cache` **congela el `.env`**. Si se cambia una variable de entorno hay
que volver a ejecutar `php artisan config:cache`; de lo contrario la aplicación
sigue usando el valor anterior.

### Disco compartido

Las dos instancias comparten la cuenta y la cuota de disco. Si una llena el
disco, caen las dos.

- Revisar el uso en cPanel → *Disk Usage*.
- Activar las alertas de cuota del hosting.
- Los backups **deben descargarse fuera del hosting**: un backup en el mismo
  disco no es un backup.

### Logs

Cada instancia escribe en su propio `storage/logs/laravel.log`. Para revisar:

```bash
tail -n 100 ~/apps/<cliente>/storage/logs/laravel.log
```

---

## 5. Regla de release

- Todas las instancias corren **el mismo tag**.
- Si una se queda atrás, se registra como deuda explícita y se nivela en el
  siguiente despliegue.
- Ninguna diferencia entre clientes vive en el código: vive en el `.env`.
  Si aparece un `if` con el nombre de un cliente, es un error de diseño.

### Registro de instancias

| Cliente | Dominio | BD | Tag desplegado | Fecha |
|---|---|---|---|---|
| — | — | — | — | — |
