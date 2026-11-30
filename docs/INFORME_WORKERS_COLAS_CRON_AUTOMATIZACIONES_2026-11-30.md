# Informe de workers, colas y automatizaciones

**Fecha de revisión:** 30 de noviembre de 2026  
**Alcance:** código del repositorio y entorno Docker Compose local en ejecución. No se verificaron los procesos cron del host, el hosting ni un despliegue productivo.

## Resumen ejecutivo

El entorno local tiene un worker de colas y un scheduler persistentes. La cola usa MySQL y, al momento de la revisión, no tenía trabajos pendientes ni fallidos. El scheduler registra el respaldo diario de la base de datos.

El hallazgo de mayor prioridad es que la reconciliación de procedimientos está programada en `app/Console/Kernel.php`, pero no aparece en `php artisan schedule:list`. El arranque actual carga `routes/console.php` y usa el Kernel base de Laravel, por lo que esa tarea no está registrada en el scheduler activo. En consecuencia, la corrección automática de estados que pretende hacer ese Job no debe considerarse operativa.

También hay un Job de caché disparado por la página administrativa `/caja`. La clave `Eps` que se comprueba no coincide con la clave `EPS` que el Job escribe; por ello, cada visita puede volver a encolarlo.

## Inventario y estado observado

| Componente | Configuración observada | Pertinencia e impacto |
|---|---|---|
| `queue` | Un worker `php artisan queue:work --tries=1`; reinicio `unless-stopped`. Driver `database`, `retry_after=90`. | Necesario para procesar Jobs asíncronos. Un fallo tiene un solo intento antes de considerarse fallido. No se especifica explícitamente el timeout ni límites de vida/cantidad de trabajos del proceso. |
| Estado de cola | `jobs`: 0 filas; `failed_jobs`: 0 filas. | Sin backlog ni fallidos en la consulta puntual. No demuestra disponibilidad histórica ni ausencia de fallos que solo estén en logs. |
| `scheduler` | `php artisan schedule:work`, reinicio `unless-stopped`. `schedule:list` mostró una tarea. | Correcto para un entorno Docker encendido; no hay servicio cron separado en el Compose. Si el entorno está apagado, no se recuperan ejecuciones perdidas. |
| `db:backup` | Diario a las 02:00, zona `America/Bogota`; retención de 14 días. Próxima ejecución reportada: 1 de diciembre de 2026 a las 02:00 de Bogotá. | Pertinente como protección de la base. El comando usa compresión, bloqueo y depura respaldos vencidos después de publicar uno exitoso. |
| Almacenamiento del backup | Por defecto `storage/app/private/backups` en el mismo proyecto/host. | No constituye una copia externa. En esta revisión no se ejecutó el respaldo ni se validó una restauración. |

Configuración y referencias: [compose.yaml](../compose.yaml), [config/queue.php](../config/queue.php), [config/backups.php](../config/backups.php), [routes/console.php](../routes/console.php) y [docs/BACKUPS_BD.md](./BACKUPS_BD.md).

## Jobs y automatizaciones encontradas

### 1. Reconciliación de estado de procedimientos

`RevertirEstadoProcedimientos` implementa `ShouldQueue` y su Kernel declara que se ejecute cada minuto. El Job:

- devuelve a pendiente procedimientos en proceso, sin resultados y sin actividad durante 24 horas;
- actualiza a terminado procedimientos con resultados que todavía no estén en un estado final;
- sincroniza las órdenes afectadas.

**Estado real:** no está en la lista de tareas activa de `schedule:list`; solo aparece `db:backup`. El scheduler no ejecutará esta tarea solo por existir en `app/Console/Kernel.php`. Las pruebas existentes llaman directamente a `handle()` y comprueban parte de la lógica, pero no prueban su registro en el scheduler.

**Pertinencia:** alta; mantiene estados y cierres de órdenes consistentes.  
**Impacto actual:** alto; los procedimientos pueden quedarse en estados obsoletos hasta que otra acción los corrija.  
**Optimización:** registrar explícitamente el Job en el scheduler cargado por la aplicación (`routes/console.php` o `withSchedule` en `bootstrap/app.php`) y comprobar que aparezca en `schedule:list`. Antes de conservar la frecuencia de un minuto, medir volumen y duración: el Job recorre candidatos con `whereHas`, actualiza conjuntos sin límite por lote y sincroniza órdenes. Evaluar ejecución cada 5–15 minutos, lotes e índices adecuados si el SLA lo permite. Añadir una prueba que falle si esta automatización desaparece o queda sin registrar.

Referencia: [app/Console/Kernel.php](../app/Console/Kernel.php), [app/Jobs/RevertirEstadoProcedimientos.php](../app/Jobs/RevertirEstadoProcedimientos.php).

### 2. Carga de catálogos de la caja administrativa

`TestJob` vuelve a consultar países, municipios y EPS verificadas y guarda esos catálogos, además de otra configuración, en caché durante 24 horas. Se despacha desde `AdministracionController::caja()` cuando faltan claves.

El controlador verifica `Eps`, pero el Job guarda y el controlador lee `EPS`. La clave no coincide; por tanto, la visita a `/caja` puede despachar repetidamente el mismo trabajo, incluso cuando las EPS ya están almacenadas. La ruta está protegida para administradores, lo que limita quién puede activar este comportamiento, pero no evita las cargas duplicadas por visitas repetidas.

**Pertinencia:** media; evita consultas de catálogos en el flujo administrativo.  
**Impacto:** carga de cola y consultas redundantes, con posible demora de la vista si los valores no se han generado.  
**Optimización:** unificar la clave, eliminar los despachos repetidos y hacer idempotente la carga (por ejemplo, con bloqueo o Job único). Si la caja necesita los datos al renderizar, definir explícitamente un fallback de carga; si no, programar la actualización de caché y permitir que la petición solo lea.

Referencias: [AdministracionController.php](../app/Http/Controllers/AdministracionController.php), [TestJob.php](../app/Jobs/TestJob.php), [config/cache.php](../config/cache.php).

## Logs y señales operativas

`storage/logs/laravel.log` contiene 24.450 líneas y registros entre el 8 y el 30 de noviembre. Se contaron 146 entradas `local.ERROR` en el archivo: muchas son errores históricos de conexión y tablas ausentes, incluidos intentos del worker de consultar la caché durante periodos en que la tabla `cache` no existía. El 30 de noviembre hay 17 errores de tablas/columnas ausentes. Estos recuentos no permiten por sí solos atribuirlos al worker ni distinguir completamente pruebas, migraciones y tráfico normal.

En la consulta actual, la conexión a la base funciona y existen las tablas `cache`, `jobs` y `failed_jobs`; la cola está vacía. Conviene conservar alertas para errores de conexión, fallos de Job y crecimiento de la cola, en vez de interpretar el estado vacío actual como garantía de estabilidad.

## Acciones recomendadas por prioridad

1. **Alta — registrar `RevertirEstadoProcedimientos` en el scheduler efectivo.** Confirmar con `schedule:list` que aparezca una sola vez y probar una ejecución controlada.
2. **Alta — eliminar el despacho repetido de `TestJob`.** Corregir `Eps`/`EPS` y aplicar deduplicación; verificar que varias visitas a `/caja` no agreguen varios Jobs.
3. **Media — hacer explícita la política del worker.** Alinear un timeout explícito (menor que `retry_after=90`), reintentos/backoff según el tipo de Job y reciclaje del worker (`--max-time` o `--max-jobs`) para limitar acumulación de memoria. Mantener `--tries=1` solo si se desea que cualquier error sea fallo terminal.
4. **Media — proteger el scheduler y la cola operativa.** Añadir healthchecks/alertas y documentar el reinicio del worker después de despliegues. Verificar que en producción exista exactamente un scheduler por instancia, o usar bloqueo distribuido si se ejecutan varias réplicas.
5. **Alta — completar la estrategia de backup.** Copiar respaldos a un destino privado independiente y probar restauraciones periódicas. No se verificó que el respaldo se haya ejecutado correctamente ni que pueda restaurarse.
6. **Media — controlar crecimiento y rendimiento.** Medir duración y consultas de la reconciliación antes de aumentar frecuencia o escalar workers; considerar lotes e índices según `EXPLAIN` sobre datos representativos.

## Comprobaciones ejecutadas

- `docker compose ps`: servicios `app`, `queue`, `scheduler`, `db`, `web` y `vite` en ejecución; MySQL saludable.
- `docker compose exec app php artisan schedule:list --verbose`: solo `db:backup`.
- Lectura de `jobs` y `failed_jobs` en MySQL: cero filas en ambas.
- `docker compose exec app php artisan queue:failed`: ningún Job fallido.
- No se dispararon Jobs ni se ejecutó un backup durante esta auditoría para evitar efectos sobre datos o almacenamiento.
