# Respaldos periódicos de MySQL

El comando `php artisan db:backup` exporta el esquema y los datos de la conexión
predeterminada de Laravel, incluidos vistas y triggers. Usa la configuración
resuelta de la conexión (`DB_*` o `DB_URL`) y un cliente `mysqldump` de MySQL o `mariadb-dump` de MariaDB.
No instala dependencias nuevas. Las rutinas y eventos SQL no se exportan; la
aplicación no los utiliza.

## Programación y configuración

Por defecto se ejecuta **todos los días a las 02:00, America/Bogota**, y conserva
las copias de los últimos **14 días**. Se puede ajustar en el `.env`:

```dotenv
DB_BACKUP_ENABLED=true
DB_BACKUP_CRON="0 2 * * *"
DB_BACKUP_TIMEZONE=America/Bogota
DB_BACKUP_RETENTION_DAYS=14
DB_BACKUP_TIMEOUT=3600
DB_BACKUP_BINARY=mysqldump
# Opcional: ruta absoluta privada, con permiso de escritura.
# DB_BACKUP_PATH=/home/usuario/backups/cliente
```

Después de cambiar estas variables, reconstruir la caché si se utiliza:

```bash
php artisan config:cache
php artisan schedule:list --timezone=America/Bogota
```

`DB_BACKUP_ENABLED=false` desactiva la programación; el comando manual sigue
disponible. Cada copia contiene toda la BD de esa instancia. En Docker solo se
ejecutan tareas mientras Docker y los servicios estén encendidos; no se recuperan
automáticamente las ejecuciones perdidas mientras el equipo estaba apagado.

## Administración desde la aplicación

El rol `admin` dispone de **Copias de seguridad** en su perfil, en el menú lateral
y en Administración → Empresa. La pantalla `/admin/backups` permite consultar las
copias de la instancia y conexión actuales, con fecha, tamaño y paginación;
crear una copia manual, descargar el `.sql.gz` y eliminar una copia con
confirmación. Crear un respaldo aplica la misma retención y bloqueo que
`php artisan db:backup`, incluso si la programación automática está desactivada.

Las rutas requieren una sesión de administrador. La creación usa `POST` (máximo
tres solicitudes por minuto), la descarga `GET /admin/backups/{backup}/descargar`
y la eliminación `DELETE /admin/backups/{backup}`. Las mutaciones llevan CSRF.
Se rechazan archivos de otra instancia o conexión, enlaces simbólicos,
temporales y rutas externas. Los archivos siguen en almacenamiento privado y
las respuestas del listado y la descarga indican `private, no-store`.

El monitor de eventos registra creación, descarga y eliminación manuales, con
el usuario y nombre del archivo, sin contenido SQL ni credenciales. La descarga
registra la entrega por el servidor, no la confirmación de guardado en el equipo.

La creación manual se ejecuta durante la solicitud web y puede tardar varios
minutos. Para bases grandes, ajustar los límites de tiempo de PHP y del servidor
web a la duración esperada o ejecutar `php artisan db:backup` por consola; los
respaldos programados siguen funcionando por consola.

## Hosting compartido con `proc_open` deshabilitado

La creación desde la aplicación necesita que PHP pueda iniciar el cliente externo
mediante `proc_open`. El acceso o no a una consola es independiente de ese permiso.
Si el registro indica `The Process class relies on proc_open, which is not available
on your PHP installation`, el proveedor deshabilitó esa función en el PHP que sirve
la web. La aplicación no puede cambiar esa restricción.

La pantalla comprueba `proc_open`, gzip y la disponibilidad de un cliente ejecutable
antes de ofrecer la creación. Si falta alguno, muestra el motivo y deshabilita el
botón. Un POST directo vuelve a comprobarlo y no crea archivos temporales ni inicia
un volcado. Las copias existentes siguen disponibles para descarga y eliminación.
El mensaje de otro respaldo en ejecución se utiliza únicamente cuando el bloqueo
está realmente ocupado; los motivos controlados se muestran sin rutas privadas,
SQL ni credenciales.

Para obtener una copia sin consola mientras exista esa limitación:

1. En cPanel, abrir **Copias de seguridad** o su asistente y descargar la copia de
   la base de datos correspondiente a esta instalación.
2. Como alternativa, abrir **phpMyAdmin**, seleccionar la base de datos de esta
   instancia y exportar todas sus tablas en formato SQL con estructura y datos.
3. Conservar el archivo descargado antes de aplicar las migraciones. No ejecutar
   cambios de estructura mientras se obtiene la copia y comprobar su restauración
   en una base separada, como se describe en el manual de restauración.

Si se quiere usar el botón de la aplicación, solicitar al proveedor que habilite
`proc_open` para la versión PHP de la web y confirme la ruta de `mysqldump` o
`mariadb-dump`. La pantalla detecta la disponibilidad en cada visita; no necesita
una migración para habilitar el botón después de corregir el entorno. Si hay que
cambiar `DB_BACKUP_BINARY` en `.env`, reconstruir la configuración desde el panel
**Actualizaciones**.

Cuando el valor predeterminado `mysqldump` no está disponible, se busca también
`mariadb-dump`. Una ruta explícita configurada se respeta y no se sustituye por
otra. El cliente de MariaDB no recibe la opción exclusiva de MySQL
`--set-gtid-purged=OFF`. Estas comprobaciones buscan archivos ejecutables; no lanzan
comandos shell al abrir la pantalla.

## Docker

`compose.yaml` incluye `scheduler`, que ejecuta `php artisan schedule:work` con
la misma imagen y el mismo volumen de archivos que `app`. Al levantar el entorno
completo también se activa este servicio. Para activarlo en un entorno existente:

```bash
docker compose up -d scheduler
docker compose exec scheduler php artisan schedule:list --timezone=America/Bogota
docker compose exec scheduler php artisan db:backup
docker compose logs --tail=100 scheduler
```

Si falta `mysqldump`, reconstruir `app` y recrear los servicios PHP:

```bash
docker compose build app
docker compose up -d app queue scheduler
```

Los archivos se guardan por defecto en `storage/app/private/backups/` del
proyecto, fuera del volumen de datos de MySQL y excluidos de Git. No ejecutar
simultáneamente otro scheduler o cron para la misma instancia.

## cPanel

Comprobar `mysqldump --version` en el hosting. Si el cliente está en otra ruta,
definirla en `DB_BACKUP_BINARY`. El usuario de BD necesita permisos para leer
tablas y exportar vistas y triggers. Se usa `--no-tablespaces` para evitar exigir
el permiso global `PROCESS`.

En **Cron Jobs**, añadir una única tarea cada minuto por instancia, con las rutas
absolutas de PHP y del proyecto. Ajustar `/home/usuario/apps/cliente` y el binario
PHP a los del hosting:

```cron
* * * * * cd /home/usuario/apps/cliente && /usr/local/bin/php artisan schedule:run >> /home/usuario/apps/cliente/storage/logs/scheduler.log 2>&1
```

El scheduler decide cuándo corresponde el backup según `DB_BACKUP_CRON` y su zona
horaria. Eliminar el cron antiguo que invocaba `mysqldump` directamente. Verificar
una primera copia con `php artisan db:backup` y revisar `php artisan schedule:list`.

## Archivos, retención y fallos

- Se generan archivos `db-<instancia>-<identificador>-<fecha>-<aleatorio>.sql.gz`.
  El identificador distingue instancia, servidor y BD para aislar la retención.
- Los directorios nuevos tienen permisos `0700` y las copias `0600`. Se rechazan
  destinos dentro de `public/` o `storage/app/public/`.
- Las credenciales se pasan mediante un archivo temporal privado, nunca como
  argumentos de consola. El archivo se elimina al terminar, también ante errores.
- El SQL se comprime por bloques. El archivo `.part` solo cambia a `.sql.gz`
  después de que `mysqldump` termine con éxito y se cierre la compresión.
- Un bloqueo de archivo impide solapar copias manuales y programadas.
- Después de completar una copia se eliminan únicamente los `.sql.gz` de esa
  instancia y conexión cuya fecha de modificación supera la retención. Si el
  volcado falla, se conservan las copias anteriores y se elimina el parcial.
- Los fallos retornan código `1` y quedan en el log configurado de Laravel
  (normalmente `storage/logs/laravel.log`), sin volcar el SQL ni stderr del cliente.
  No hay notificaciones externas configuradas.

El volcado usa `--single-transaction --quick` para obtener una copia consistente
de tablas InnoDB mientras continúa el uso de la aplicación. No ejecutar migraciones
ni cambios de estructura durante el respaldo. Las tablas no transaccionales
requieren una estrategia de bloqueo propia. Referencia:
[manual de mysqldump de MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html).

Las copias están comprimidas, sin cifrado adicional. Descargarlas o replicarlas a
un destino privado fuera de este equipo/hosting, con acceso restringido. La copia
externa no queda automatizada hasta definir y configurar ese destino. Estos
respaldos cubren la BD; archivos como firmas, logos y `.env` requieren su propio
respaldo.

## Verificar y restaurar

Para una prueba completa de borrado y recuperación en un contenedor temporal,
seguir el [manual de restauración de la base de datos](./RESTAURACION_BD.md).
Incluye la preparación de `/tmp`, la selección del respaldo y la solución al
error de archivos de 0 bytes.

Comprobar la integridad de una copia, sin imprimir datos de pacientes:

```bash
gzip -t /ruta/privada/copia.sql.gz
```

Validar la restauración periódicamente en una **BD de prueba vacía y separada**,
usando un usuario con permisos sobre esa BD. Crear la BD antes de importar y
confirmar el servidor y nombre de destino:

```bash
umask 077
gunzip -c /ruta/privada/copia.sql.gz > /ruta/privada/restauracion.sql
mysql -h HOST_PRUEBAS -u USUARIO_PRUEBAS -p BD_PRUEBAS < /ruta/privada/restauracion.sql
rm /ruta/privada/restauracion.sql
```

El SQL puede reemplazar tablas existentes: usar siempre una BD
de prueba para validar. Comprobar tablas, conteos y una muestra de órdenes y
resultados antes de considerar recuperable la copia.
