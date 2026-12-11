# Entorno de desarrollo: WSL 2 + Docker

Guía para montar DinamyLAB en Windows usando WSL 2 y Docker. Reemplaza el
entorno anterior (XAMPP / PHP en Windows + SQLite).

## Qué cambió

| Antes                         | Ahora                                   |
|-------------------------------|-----------------------------------------|
| PHP 8.2.12 de XAMPP (Windows) | PHP 8.5 en contenedor (último parche)   |
| SQLite (`database.sqlite`)    | MySQL 8.4 en contenedor                 |
| `php artisan serve`           | nginx + PHP-FPM                         |
| `npm/pnpm run dev` en Windows | Vite en contenedor (Node 22 + pnpm)     |
| Laravel 12                    | Laravel 13                              |
| `vendor/` versionado en git   | `vendor/` fuera de git (`composer install`) |

> ⚠️ **Seguridad:** PHP 8.2.12 es vulnerable a PHP2Shell
> (CVE-2026-109618 / CVE-2026-109619, ejecución remota de código, explotada
> activamente). Si aún tienes XAMPP corriendo, apágalo o actualízalo.

El proyecto usa **Laravel 13** y exige PHP `^8.5` (ver `composer.json`).

## Requisitos (una sola vez)

1. **WSL 2 con Ubuntu.** En PowerShell como administrador:
   ```powershell
   wsl --install -d Ubuntu
   ```
   Reinicia y crea tu usuario de Linux cuando lo pida.

2. **Docker Desktop** para Windows, y activar la integración con WSL:
   *Settings → Resources → WSL Integration → activar tu distro (Ubuntu)*.

   Verifica desde la terminal de Ubuntu:
   ```bash
   docker --version
   docker compose version
   ```

3. **Git dentro de WSL** con tu identidad:
   ```bash
   sudo apt update && sudo apt install -y git
   git config --global user.name "Tu Nombre"
   git config --global user.email "tu@correo.com"
   ```

## Clonar el proyecto

Clona **dentro del sistema de archivos de Linux** (`~/...`), no en `/mnt/c/...`.
Desde `/mnt/c` todo es muchísimo más lento y el HMR de Vite no detecta cambios.

```bash
mkdir -p ~/Projects && cd ~/Projects
git clone <url-del-repo> dinamyLab
cd dinamyLab
```

Para abrirlo en VS Code: `code .` (requiere la extensión **WSL**).

## Primer arranque

```bash
cp .env.example .env
```

Edita `.env` y cambia **`DB_PASSWORD`** y **`DB_ROOT_PASSWORD`** (cualquier valor;
solo es tu BD local). Puedes generarlas con `openssl rand -hex 16`.

```bash
docker compose up -d --build                     # construye y levanta todo
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose restart queue                     # el worker necesita la tabla jobs
```

La primera vez, el contenedor `vite` instala dependencias con pnpm; tarda un
par de minutos. Sigue el progreso con `docker compose logs -f vite`.

Abre **http://localhost:8000**.

## Servicios

| Servicio | Qué es                     | Puerto en tu máquina     |
|----------|----------------------------|--------------------------|
| `web`    | nginx                      | `8000` (`APP_PORT`)      |
| `app`    | PHP 8.5-FPM (Laravel)      | —                        |
| `queue`  | `php artisan queue:work`   | —                        |
| `scheduler` | Respaldos diarios y tareas programadas | —              |
| `db`     | MySQL 8.4                  | `3307` (`FORWARD_DB_PORT`) |
| `vite`   | Vite dev server + HMR      | `5173`                   |

Los datos de MySQL viven en el volumen `dbdata`; sobreviven a `docker compose down`.

### Conectarse a la BD (DBeaver, Workbench, etc.)

- Host: `127.0.0.1`, puerto: `3307`
- Usuario / clave / base: los de `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE` en `.env`

Se usa `3307` para no chocar con un MySQL de XAMPP en `3306`.

## Comandos del día a día

```bash
docker compose up -d                 # levantar
docker compose down                  # apagar (conserva la BD)
docker compose ps                    # estado de los servicios
docker compose logs -f app           # logs (app, queue, vite, db, web)

docker compose exec app php artisan <comando>
docker compose exec app composer <comando>
docker compose exec app php artisan tinker
docker compose run --rm --no-deps \
  -e APP_ENV=testing \
  -e APP_CONFIG_CACHE=/tmp/dinamylab-test-config.php \
  -e APP_ROUTES_CACHE=/tmp/dinamylab-test-routes.php \
  -e APP_EVENTS_CACHE=/tmp/dinamylab-test-events.php \
  -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= \
  app php artisan test --compact

docker compose exec vite corepack pnpm <comando>   # p. ej. pnpm build
docker compose exec db mysql -u root -p            # consola MySQL
```

Tip: un alias en `~/.bashrc` ahorra escribir:
```bash
alias art='docker compose exec app php artisan'
```

### Backups periódicos de la BD

El servicio `scheduler` ejecuta un respaldo diario a las **02:00 de Bogotá** y
conserva **14 días** en `storage/app/private/backups/`. Para activarlo y verificar
una copia manual:

```bash
docker compose up -d scheduler
docker compose exec scheduler php artisan schedule:list --timezone=America/Bogota
docker compose exec scheduler php artisan db:backup
```

El equipo y Docker deben estar encendidos a la hora programada. La copia manual
usa los mismos controles y retención. Configuración, manejo de fallos, copia
externa y restauración en [BACKUPS_BD.md](./BACKUPS_BD.md).

### Generar el esquema de la BD

Laravel ejecuta `mysqldump` dentro de `app`. La imagen PHP incorpora `mysql`
y `mysqldump` desde la imagen oficial `mysql:8.4`, la misma versión que usa
el servicio `db`; `pdo_mysql` por sí solo no instala estos comandos.

Si tienes una imagen anterior y aparece `mysqldump: not found`, reconstruye
la imagen y recrea los servicios que la usan:

```bash
docker compose build app
docker compose up -d --no-deps app queue scheduler
docker compose exec app mysqldump --version
docker compose exec app php artisan schema:dump
```

El esquema se guarda en `database/schema/mysql-schema.sql` con la conexión
predeterminada del proyecto. Para consolidar las migraciones, ejecuta
`docker compose exec app php artisan schema:dump --prune`: después de generar
el esquema, **elimina todos los archivos de `database/migrations`**. Revisa el
volcado antes de usar esa opción y versiona el esquema junto con la eliminación
de las migraciones.

### Reiniciar la BD desde cero

```bash
docker compose exec app php artisan migrate:fresh --seed
```

> Borra **todos** los datos locales.

## Actualización mensual de defaults de parámetros

El scheduler registra `parametros:actualizar-defaults` para el **día 14 a las 03:00 de Colombia**.
Se ejecuta como proceso separado con `runInBackground()`, sin ocupar el worker de la cola habitual.
La base agrega los resultados por parámetro y devuelve únicamente la moda, su frecuencia y el total.
Los parámetros se leen en lotes de 100; no hay una transacción que abarque todo el histórico ni
bloqueos de lectura sobre procedimientos o resultados. Cada cambio usa una actualización breve y
condicional para conservar modificaciones manuales concurrentes.

Revisar la programación y simular el cálculo sin aplicar cambios:

```bash
docker compose exec -T scheduler php artisan schedule:list --timezone=America/Bogota
docker compose exec -T app php artisan parametros:actualizar-defaults --dry-run
```

Para aplicar el cálculo manualmente, ejecutar el mismo comando sin `--dry-run`.
Un bloqueo de caché evita ejecuciones simultáneas, incluidas las manuales; el scheduler también
usa `withoutOverlapping()` y `onOneServer()`. Los logs contienen IDs y cantidades, sin valores
clínicos. Repetir la tarea no reescribe defaults que ya coinciden. Los cambios ya completados se
conservan si una ejecución falla y los pendientes pueden calcularse de nuevo.

El servicio `scheduler` debe estar encendido; si falta, usar `docker compose up -d scheduler`.
Como las demás tareas de este entorno, no recupera automáticamente una ejecución perdida mientras
Docker estaba apagado. No se necesita una nueva cola, un worker adicional ni una migración.

## Cosas a tener en cuenta

- **`vendor/` no está en git.** Después de clonar, o cuando cambie
  `composer.lock`, ejecuta `docker compose exec app composer install`.
- **Los tests usan SQLite en memoria** (`phpunit.xml`), no MySQL. `tests/TestCase.php`
  comprueba la configuración efectiva antes de migrar o limpiar tablas y aborta si
  no es `APP_ENV=testing` con SQLite `:memory:`. Así, una configuración MySQL
  cacheada no llega a conectarse. Ejecuta la suite con el comando `docker compose run`
  de arriba: usa cachés aisladas y no requiere que el contenedor MySQL esté iniciado.
  Los tests nunca deben apuntar al servicio `db` ni a la base de desarrollo.
- **Búsquedas `LIKE`:** MySQL con `utf8mb4_unicode_ci` no distingue mayúsculas
  ni tildes (`jose` encuentra `José`). SQLite sí distinguía tildes, así que el
  comportamiento de búsqueda mejora, no empeora.
- **MySQL es más estricto que SQLite** con tipos y llaves foráneas: las nuevas
  migraciones deben probarse en este entorno, no solo en SQLite.
- **Zona horaria** de PHP y MySQL: `America/Bogota`.

## Problemas comunes

| Síntoma | Solución |
|---------|----------|
| `docker: command not found` en WSL | Activar la integración WSL en Docker Desktop y reabrir la terminal. |
| `queue` en estado *Restarting* | Aún no corriste `migrate`. Ejecútalo y `docker compose restart queue`. |
| `mysqldump: not found` al ejecutar `schema:dump` | Reconstruye la imagen PHP y recrea `app` y `queue` (ver «Generar el esquema de la BD»). |
| Error de permisos en `storage/` o archivos creados como root | Tu UID no es 1000 (`id -u`). Agrega `UID=` y `GID=` con tus valores al `.env` y `docker compose up -d --build`. |
| Puerto 8000 / 3307 / 5173 ocupado | Cambia `APP_PORT` o `FORWARD_DB_PORT` en `.env`, o apaga el proceso que lo usa (XAMPP). |
| Estilos/JS no cargan, o cargan versiones viejas | Revisa `docker compose logs vite`. Si existe `public/hot` sin Vite corriendo, bórralo. |
| `ERR_PNPM_IGNORED_BUILDS` | Ya resuelto en `pnpm-workspace.yaml` (`allowBuilds`). Si aparece otro paquete, agrégalo ahí. |
| Cambios en el código no se reflejan | Confirma que el proyecto está en `~/...` y no en `/mnt/c/...`. |
