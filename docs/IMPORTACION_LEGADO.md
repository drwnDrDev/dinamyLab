# Importación de operaciones del sistema anterior

El archivo `storage/app/private/backups/eventos6_lara764.sql` contiene modelos
anteriores a los actuales. Se lee como datos: sus sentencias SQL nunca se ejecutan
sobre la base de la aplicación.

## Alcance y criterios acordados

Se reemplazan las operaciones actuales por las operaciones normalizadas que
superan la validación. Se conservan los catálogos, usuarios, empleados, permisos,
empresa, sedes, exámenes, parámetros, opciones, referencias y configuración.
También se conservan los teléfonos y direcciones de sedes, empresa y empleados.

Los criterios acordados para esta fuente son:

- Sede de destino: **Laboratorio, ID 1**.
- Usuario técnico de la importación: administrador actual, ID 1. No se importa el
  usuario del sistema anterior ni se atribuyen sus credenciales a usuarios actuales.
- Diagnóstico principal: `Z017`; finalidad: `15`; modalidad: `01`; vía de ingreso:
  `01`; servicio: `706`. Los códigos deben existir en los catálogos actuales.
- Los totales se calculan sumando el valor actual de cada examen importado, con
  sus cantidades. La orden indica que se valoró a precios actuales. Los abonos
  permanecen desconocidos; no se inventan pagos ni facturas históricas.
- Los casos dudosos y sus dependencias se separan en un archivo privado de
  pendientes. Nunca se fusionan personas automáticamente por tener igual documento.
- Carnets, talleres, evaluaciones y referencias de fotos se conservan en un
  archivo privado de legado, sin crear modelos nuevos.

## Correspondencias entre modelos

| Origen | Destino | Regla |
|---|---|---|
| `personas` | `personas` | Tipos de documento por código RIPS; sexo F/M conservado; IDs nuevos y tabla de equivalencias. |
| `contactos.telefono` | `telefonos` | Teléfonos únicos por persona. |
| `contactos.email` | `correos_electronicos` | Correo principal más reciente disponible. |
| `contactos.direccion` | `direcciones` | Dirección más reciente, municipio por códigos y zona rural/urbana. |
| Localidades de Bogotá | Municipio actual del distrito | Se conserva la localidad en la dirección cuando se consolida al distrito. Todos los contactos originales quedan archivados. |
| Referencia de factura y paciente | `ordenes_medicas` | Agrupación por referencia y paciente; número `LEG-<referencia>-<persona>`. No se crea una factura fiscal. |
| `procedimientos` | `procedimientos`, `orden_examen` | Examen por equivalencia de nombre/CUPS revisable y cantidades recalculadas tras separar pendientes. |
| `procedimientos.resultado` | `resultados` | Se extrae `data`, se vinculan las claves a parámetros existentes y se conservan los valores, sin cambiar sus unidades ni convertir resultados. |

El JSON antiguo admite `data: [{...}]` y `data: {...}`. Las variantes de guiones y
subrayados en claves se normalizan. Las observaciones singular/plural se vinculan
cuando existe un único parámetro compatible. No se crean parámetros faltantes.

Si el JSON apunta a una persona, examen o referencia distintos de los de su fila,
el procedimiento se considera dudoso. Las fechas inválidas o futuras también se
separan. Los datos originales permanecen en el archivo privado para su revisión.

El origen solo indica si una persona es extranjera; no identifica su país. Sin
una corrección explícita, estos casos quedan pendientes. Los tipos `PS` y `PT`
requieren equivalencias revisadas cuando no tienen una correspondencia única.

Los profesionales antiguos no se vinculan a empleados actuales por coincidencia
de ID. Sin una equivalencia explícita, `empleado_id` queda nulo. La exportación
RIPS exige un profesional identificado y deberá completarse antes de exportar esos
procedimientos. El estado propuesto se deriva de la presencia de resultados:
`terminado` si hay algún valor no vacío; `pendiente` en otro caso.

## Generar y revisar el plan

El comando de normalización solo lee la base actual y genera archivos privados:

```bash
docker compose exec -T app php artisan legacy:normalizar \
  storage/app/private/backups/eventos6_lara764.sql --sede=1
```

El directorio de salida se forma con el nombre y los primeros doce caracteres
del SHA-256 del volcado. Para esta fuente:

```text
storage/app/private/legacy/eventos6-lara764-1398e77ca08f/
```

| Archivo | Contenido |
|---|---|
| `reporte.json` | Conteos, incidencias, cantidades pendientes y huellas de la base de destino. |
| `normalizado.json` | Plan importable, tablas normalizadas y correspondencias de IDs. |
| `pendientes.json` | Registros originales dudosos, dependencias e incidencias. |
| `legado_operativo.json` | Archivo de las operaciones originales, incluidos modelos sin equivalente y campos adicionales como WhatsApp. |
| `mapa.ejemplo.json` | Plantilla para indicar equivalencias y correcciones. |
| `mapa.aprobado.json` | Criterios acordados para esta importación. |

Estos archivos contienen datos privados. Se crean con permisos `0600` en un
directorio privado y quedan excluidos de Git. Las referencias a fotos no incluyen
los archivos de imagen: estos requieren una copia separada.

Para regenerar con los criterios acordados:

```bash
docker compose exec -T app php artisan legacy:normalizar \
  storage/app/private/backups/eventos6_lara764.sql \
  --mapa=storage/app/private/legacy/eventos6-lara764-1398e77ca08f/mapa.aprobado.json
```

Revisar `reporte.json` y `normalizado.json` antes de reemplazar datos. El campo
`apto_para_importar` debe ser `true`. Con `separar_pendientes: true`, las incidencias
por registro se archivan junto con sus dependencias; los errores globales, como
una sede inexistente o códigos obligatorios sin definir, siguen bloqueando todo.

El mapa permite `examenes`, `parametros`, `tipos_documento`, `municipios`,
`prestadores`, correcciones por ID en `personas` y `procedimientos`, y fusiones
explícitas en `fusionar_personas`. Conservar una copia de las correcciones y volver
a ejecutar la simulación para incorporar los casos revisados.

## Ejecutar el reemplazo

Antes de ejecutar, conservar los conteos y archivos del plan. Detener los procesos
que puedan escribir y activar mantenimiento:

```bash
docker compose stop queue scheduler
docker compose exec -T app php artisan down
```

Obtener el SHA-256 del archivo revisado:

```bash
sha256sum storage/app/private/legacy/eventos6-lara764-1398e77ca08f/normalizado.json
```

Reemplazar `SHA256_REVISADO` por ese valor exacto:

```bash
docker compose exec -T app php artisan legacy:reemplazar \
  storage/app/private/legacy/eventos6-lara764-1398e77ca08f/normalizado.json \
  --confirmar=SHA256_REVISADO
```

El comando exige mantenimiento y confirmación del archivo, crea un respaldo
completo de la base actual y ejecuta el reemplazo dentro de una transacción.
Requiere InnoDB en MySQL. Utiliza `DELETE` e inserciones por lotes, sin `TRUNCATE`,
sin desactivar llaves foráneas y sin ejecutar migraciones ni seeders.

Si los datos cambiaron desde la simulación, el plan se rechaza. Regenerarlo y
revisarlo antes de volver a intentar. Los errores de inserción o diferencias en
los catálogos provocan rollback. Un plan aplicado tampoco puede repetirse sin
una nueva simulación.

La comprobación de configuración compara el contenido de las tablas protegidas
antes y después del reemplazo, incluidos los contactos de entidades administrativas.
Los IDs de personas, órdenes y procedimientos importados superan los IDs actuales,
para evitar reutilizar las referencias de los eventos de auditoría anteriores.
La auditoría, sesiones y contadores de configuración se conservan.

Al finalizar, verificar conteos y consultar algunas historias y resultados desde
la aplicación. Restaurar los servicios que estaban activos antes de la operación:

```bash
docker compose exec -T app php artisan up
docker compose start queue scheduler
```

## Verificación y recuperación

La herramienta se prueba con registros sintéticos en SQLite, incluyendo protección
de catálogos y contactos administrativos, aislamiento de casos dudosos, rechazo de
planes obsoletos y rollback con datos anteriores. Antes del reemplazo de esta fuente
se ensaya también la importación completa en un MySQL 8.4 aislado con una copia de
la base actual.

El respaldo previo permite recuperar el estado anterior si una revisión posterior
encuentra problemas. Seguir el [manual de restauración](./RESTAURACION_BD.md) para
comprobarlo primero en una base separada. Conservar el volcado original, el mapa,
el plan y los pendientes para poder reconstruir el proceso.

## Resultado del reemplazo del 3 de diciembre de 2026

La importación se aplicó con el mapa acordado y el usuario administrador ID 1.
Los conteos verificados fueron:

| Destino | Filas |
|---|---:|
| Personas | 10.494 |
| Teléfonos | 5.284 |
| Correos electrónicos | 9 |
| Direcciones | 10.493 |
| Órdenes médicas | 10.053 |
| Procedimientos | 20.627 |
| Resultados | 86.619 |

Quedaron en pendientes 807 personas, 836 contactos, 5.809 procedimientos y las
referencias a dos exámenes antiguos con CUPS discrepantes. Algunas causas se
superponen: documentos duplicados, país desconocido, tipo de documento ambiguo,
fechas anómalas o discrepancias entre los identificadores de la fila y su JSON.
Esos registros se conservan para revisión en `pendientes.json` y en el archivo
original del legado.

La comparación posterior confirmó que los catálogos y la configuración no
cambiaron. Se verificaron cero resultados vinculados a parámetros de un examen
distinto del procedimiento y se construyeron correctamente 20 reportes de muestra,
uno por examen con procedimientos terminados disponible en la importación.
La aplicación, la cola y el programador de tareas quedaron activos.

El respaldo anterior al reemplazo es:

```text
storage/app/private/backups/db-local-d088ab8a605a-20261203_224355_565773-8223d52c.sql.gz
```

La evidencia privada está en `verificacion_importacion.json` y `ensayo_mysql.json`,
junto al plan y a los pendientes. El plan aplicado queda obsoleto para una nueva
importación porque la base de destino ya cambió; regenerarlo antes de incorporar
correcciones posteriores.
