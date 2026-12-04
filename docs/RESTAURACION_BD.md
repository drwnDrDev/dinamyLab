# Restauración de la base de datos

Este manual permite comprobar un respaldo de DinamyLAB mediante una prueba de
borrado y restauración completa en MySQL 8.4. La prueba utiliza un contenedor
temporal con almacenamiento propio, separado de la base de datos de la aplicación.

La pantalla del administrador permite crear y descargar copias. La restauración
se realiza mediante la consola de MySQL.

## Preparación

- Docker debe estar funcionando. Los comandos de terminal están escritos para
  Bash en Linux o WSL, con `gzip` y `mktemp` disponibles.
- Se necesita una copia `.sql.gz` y espacio para el SQL descomprimido y la base
  restaurada.
- Ejecutar los comandos desde la raíz del proyecto y mantener la misma terminal
  abierta: las variables `copia` y `sql_prueba` pertenecen a esa sesión. Al abrir
  otra terminal, hay que volver a definirlas.
- Ejecutar los bloques SQL únicamente dentro del contenedor
  `dinamylab-restauracion`. El borrado del paso 6 afecta toda la base de prueba.

Por ejemplo, para entrar a la carpeta del proyecto:

```bash
cd ~/proyectos/dinamyLab
```

## 1. Crear y localizar el respaldo

Entrar como administrador a **Perfil → Administrar copias de seguridad → Crear
copia de seguridad → Descargar**.

También se puede generar una copia desde el entorno Docker del proyecto:

```bash
docker compose exec -T app php artisan db:backup
```

Por defecto, las copias del servidor se guardan en
`storage/app/private/backups/`. Si se configuró `DB_BACKUP_PATH`, utilizar ese
directorio. Para listar las copias de la ubicación predeterminada:

```bash
ls -lh storage/app/private/backups/*.sql.gz
```

Si se descargó el respaldo desde el navegador, localizarlo en su carpeta de
Descargas. La ruta debe ser accesible desde la terminal de Linux o WSL usada
para la prueba.

Asignar la ruta real a la variable `copia`. Reemplazar `NOMBRE_REAL.sql.gz` por el
nombre completo del respaldo elegido:

```bash
copia='storage/app/private/backups/NOMBRE_REAL.sql.gz'
```

También se puede usar una ruta absoluta. Las comillas permiten rutas con espacios.

## 2. Verificar la ruta y el archivo comprimido

```bash
printf 'Archivo seleccionado: %s\n' "${copia:-}"
ls -lh -- "$copia"
gzip -t "$copia"
```

`ls` debe mostrar el archivo seleccionado con un tamaño mayor que cero.
`gzip -t` debe terminar sin errores; cuando la verificación es correcta,
normalmente no muestra salida. Esta comprobación verifica la integridad del
archivo comprimido; la importación posterior comprueba que el SQL pueda cargarse.

**Si aparece un error, corregir la ruta o elegir otra copia antes de continuar.**

## 3. Crear el contenedor temporal

El contenedor temporal es una segunda instancia de MySQL en el mismo Docker.
Se llama `dinamylab-restauracion`, tiene sus propios datos y se crea sin red ni
puertos publicados. No requiere cambiar el `.env` del proyecto.

Si ya se creó siguiendo este manual, comprobar que esté en ejecución y continuar
con el paso 4. Este comando solo consulta su estado:

```bash
docker ps -a --filter name=dinamylab-restauracion
```

Para crearlo por primera vez, escribir una contraseña temporal no vacía y
recordarla; MySQL la solicitará en el paso 5:

```bash
read -rsp 'Contraseña temporal de la prueba: ' CLAVE_PRUEBA
printf '\n'

docker run --rm -d \
  --name dinamylab-restauracion \
  --network none \
  -e MYSQL_ROOT_PASSWORD="${CLAVE_PRUEBA:?Escriba una contraseña temporal no vacía}" \
  mysql:8.4

unset CLAVE_PRUEBA
```

La opción `--rm` hace que el contenedor y su volumen anónimo se eliminen al
detenerlo. Mantenerlo encendido hasta terminar la comprobación de recuperación.

## 4. Descomprimir y copiar el respaldo

**No se necesita crear una carpeta `tmp` en el proyecto.** `/tmp` es el directorio
temporal de Linux o WSL. `mktemp` crea allí un archivo con un nombre único y
guarda su ruta en `sql_prueba`.

El `/tmp` del contenedor es otro directorio, dentro de ese contenedor.
`docker cp` copia el archivo entre ambos entornos.

Ejecutar este bloque en la misma terminal donde se definió `copia`:

```bash
umask 077
sql_prueba=$(mktemp /tmp/dinamylab-restauracion.XXXXXX)

test -n "${copia:-}" &&
test -r "$copia" &&
test -s "$copia" &&
gzip -t "$copia" &&
gzip -dc "$copia" > "$sql_prueba" &&
test -s "$sql_prueba" &&
docker cp "$sql_prueba" dinamylab-restauracion:/tmp/copia.sql
```

Los operadores `&&` hacen que la siguiente operación solo se ejecute si la
anterior termina correctamente. Así se evita copiar un SQL vacío cuando la ruta
no está definida, el archivo no existe o la descompresión falla.

Comprobar los tamaños en ambos entornos:

```bash
ls -lh -- "$sql_prueba"
docker exec dinamylab-restauracion ls -lh /tmp/copia.sql
```

Ambos archivos deben tener el mismo tamaño y ser mayores que cero. Si no se
cumple, corregir el problema antes de importar.

## 5. Restaurar una primera vez y registrar los datos

Abrir el cliente MySQL del contenedor temporal:

```bash
docker exec -it dinamylab-restauracion mysql -u root -p
```

Introducir la contraseña temporal del paso 3. Si el servidor todavía está
iniciando y no permite conectarse, esperar unos segundos y repetir el comando.
Para consultar el arranque desde Bash:

```bash
docker logs --tail 40 dinamylab-restauracion
```

Al entrar aparece el indicador `mysql>`. Los bloques con lenguaje `sql` se
ejecutan allí; los bloques `bash` se ejecutan en la terminal del equipo.
No copiar los indicadores de la consola junto con los comandos.

Crear una base vacía e importar el SQL:

```sql
CREATE DATABASE dinamylab_restauracion_prueba
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE dinamylab_restauracion_prueba;

SELECT DATABASE();

SOURCE /tmp/copia.sql;
```

`SELECT DATABASE()` debe mostrar `dinamylab_restauracion_prueba`.
Si la creación indica que la base ya existe, o la importación muestra cualquier
`ERROR`, detener la prueba y revisar el estado antes de ejecutar el borrado.
El mensaje final de una importación no garantiza que todos sus comandos hayan
terminado correctamente: revisar también los mensajes anteriores.

Consultar los conteos de referencia:

```sql
SELECT
  (SELECT COUNT(*) FROM personas) AS personas,
  (SELECT COUNT(*) FROM ordenes_medicas) AS ordenes,
  (SELECT COUNT(*) FROM resultados) AS resultados;
```

Anotar los tres valores. Si todos son cero, elegir un respaldo con datos para
que la prueba permita comprobar su recuperación. Anotar también algunos IDs de
órdenes y resultados conocidos para revisar sus relaciones después de restaurar.
Mantener abierta la sesión de MySQL.

## 6. Simular la pérdida de los datos de prueba

**Este paso borra por completo `dinamylab_restauracion_prueba`. Ejecutarlo solo
en la sesión MySQL del contenedor temporal del paso 5.**

```sql
SELECT DATABASE();

DROP DATABASE dinamylab_restauracion_prueba;

CREATE DATABASE dinamylab_restauracion_prueba
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE dinamylab_restauracion_prueba;

SHOW TABLES;
```

`SHOW TABLES` debe mostrar que la base está vacía. Esto confirma que se simuló
una pérdida completa de las tablas y sus datos.

## 7. Restaurar y comprobar la recuperación

En la misma sesión MySQL:

```sql
SOURCE /tmp/copia.sql;

SELECT
  (SELECT COUNT(*) FROM personas) AS personas,
  (SELECT COUNT(*) FROM ordenes_medicas) AS ordenes,
  (SELECT COUNT(*) FROM resultados) AS resultados;
```

La prueba se considera satisfactoria cuando:

- La importación termina sin errores.
- Los tres conteos coinciden con los anotados en el paso 5.
- Las órdenes y resultados seleccionados conservan sus datos y relaciones.

La comparación de conteos es una comprobación inicial; revisar también registros
representativos permite detectar problemas que no cambian la cantidad de filas.

Este procedimiento comprueba la restauración de la base de datos. Para verificar
pantallas e inicio de sesión, se necesita una segunda instalación de la aplicación
conectada a la base restaurada y con los archivos necesarios. El contenedor de
este manual se mantiene aislado de la red de la aplicación.

## 8. Limpiar los archivos y el contenedor de prueba

Salir del cliente MySQL:

```sql
EXIT;
```

En la terminal de Linux o WSL donde se definió `sql_prueba`:

```bash
docker stop dinamylab-restauracion
rm -- "$sql_prueba"
unset sql_prueba copia
```

Al detener el contenedor creado con `--rm` se elimina el entorno temporal,
incluido el SQL copiado dentro de él y su base restaurada. El comando `rm`
elimina el SQL descomprimido del equipo. Conservar el respaldo original `.sql.gz`.

## Solución del error de archivo de 0 bytes

Si aparecen estos mensajes:

```text
gzip: .gz: No such file or directory
Successfully copied 0B ... to dinamylab-restauracion:/tmp/copia.sql
```

La variable `copia` está vacía o no tiene una ruta válida. La redirección `>` puede
crear un archivo vacío aunque `gzip` falle; si se ejecuta `docker cp` por separado,
ese archivo vacío también puede copiarse correctamente.

Para corregirlo:

1. Volver al paso 1 y localizar el archivo real.
2. Definir de nuevo `copia` en la terminal actual.
3. Ejecutar la verificación del paso 2.
4. Repetir el bloque completo del paso 4, incluidos los `&&`.
5. Confirmar que ambos SQL tienen un tamaño mayor que cero.

La nueva copia reemplaza `/tmp/copia.sql` en el contenedor. Si la base de prueba
ya recibió una importación parcial, corregir primero el archivo y reiniciar la
prueba desde una base vacía dentro del contenedor temporal.

Otros problemas frecuentes:

| Mensaje o situación | Acción |
|---|---|
| `No such container: dinamylab-restauracion` | Crear el contenedor del paso 3. Si se detuvo uno creado con `--rm`, hay que crearlo y copiar el SQL otra vez. |
| `The container name ... is already in use` | Consultar su estado con `docker ps -a --filter name=dinamylab-restauracion`. Si es el contenedor de esta prueba y está en ejecución, continuar con el paso 4. |
| `Access denied` al entrar a MySQL | Usar la contraseña temporal del paso 3. |
| Error de conexión al iniciar MySQL | Esperar a que termine el arranque, consultar los logs y repetir la conexión. |
| `Permission denied` al leer el respaldo | Usar una copia descargada en un directorio al que el usuario de la terminal tenga acceso. |
| `Unknown database` o tablas inexistentes | Revisar la creación, selección e importación de la base de prueba y sus mensajes de error. |

## Alcance del respaldo

La recuperación vuelve al estado guardado en el respaldo elegido. Los cambios
posteriores requieren otra copia o una estrategia adicional de recuperación.
Estas copias cubren la base de datos; firmas, logos, archivos adjuntos y `.env`
requieren su propio respaldo.

Referencias:

- [Respaldos periódicos y configuración de DinamyLAB](./BACKUPS_BD.md).
- [Entorno Docker y WSL del proyecto](./ENTORNO_DOCKER_WSL.md).
- [Restaurar respaldos SQL en MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/reloading-sql-format-dumps.html).
