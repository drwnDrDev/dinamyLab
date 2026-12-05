# Importación de operaciones del sistema anterior

El archivo `storage/app/private/backups/eventos6_lara764.sql` contiene modelos
anteriores a los actuales. Se lee como datos: sus sentencias SQL nunca se ejecutan
sobre la base de la aplicación.

## Plan de incorporación incremental — 4 de diciembre de 2026

**Estado: propuesta pendiente de implementación.** Este plan rige las próximas
incorporaciones del histórico. La herramienta disponible `legacy:reemplazar`
elimina operaciones existentes: no satisface la prioridad actual de conservar
producción. Los comandos y servicios nuevos mencionados abajo aún no existen.
Las secciones posteriores describen el reemplazo anterior y su evidencia; no son
el procedimiento propuesto para incorporar los pendientes.

### 1. Reglas de integridad y prioridad

1. Los datos registrados o corregidos mediante el flujo normal de la aplicación
   tienen prioridad sobre cualquier volcado anterior, incluso cuando la fecha
   `updated_at` del legado parezca posterior. La procedencia prevalece sobre una
   fecha de migración o un reloj no fiable.
2. Las personas existentes conservan sus IDs, documentos vigentes, nombres,
   nacimiento, sexo, contactos y relaciones. Inicialmente se incorporan sus
   procedimientos faltantes **sin actualizar sus datos personales**. Las
   diferencias se registran como propuestas privadas para revisión.
3. Una ampliación posterior podrá completar campos realmente desconocidos solo
   con procedencia por campo y escritura condicional. Un valor vacío borrado por
   el usuario no se considera desconocido. Sin evidencia para distinguirlos, se
   conserva el valor actual, incluido el vacío.
4. Para personas nuevas se toma la versión legacy válida más reciente por campo,
   conservando sus versiones y fechas originales. Normalizar al esquema actual
   significa adaptar nombres de campos, códigos y relaciones; no rejuvenecer
   información antigua ni alterar valores clínicos.
5. Los usuarios de acceso existentes conservan credenciales, permisos, roles,
   verificaciones y vinculaciones. Una persona antigua no crea ni modifica una
   cuenta de acceso por coincidencia de nombre o correo.
6. No se reutilizan IDs antiguos como claves actuales, no se borran operaciones,
   no se restauran automáticamente registros eliminados y no se ejecutan
   `refresh`, seeders ni restauraciones sobre producción para incorporar historia.
7. Los cambios son aditivos y trazables por lote. La simulación no escribe datos
   operativos. El SQL antiguo se sigue leyendo como datos, sin ejecutarlo.

### 2. Línea base y recuperación prioritaria

Los archivos privados del reemplazo anterior contienen 26.436 procedimientos de
origen: 20.627 normalizados y 5.809 pendientes. Estas cifras describen ese archivo
y ese ensayo local; antes de aplicar nada se debe comprobar qué existe realmente
hoy en producción, incluidos registros corregidos, anulados, eliminados o
trasladados después de la incorporación anterior.

El cruce de `pendientes.json` con sus incidencias permite priorizar así:

| Prioridad | Causa que afecta al procedimiento | Procedimientos pendientes afectados | Acción propuesta |
|---|---|---:|---|
| 1 | Dos equivalencias de examen con CUPS discrepantes | 3.995 | Revisar equivalencias clínicas y códigos históricos. Conservar ambos códigos y documentar cada equivalencia aprobada. No decidir solo por el nombre. |
| 2 | País de origen desconocido en la persona antigua | 1.412 | Reutilizar la identidad y datos actuales cuando exista una correspondencia segura. No descartar procedimientos porque el dato administrativo antiguo esté incompleto. |
| 3 | Identificadores distintos entre fila y JSON | 579 | Contrastar referencias, persona y examen; conservar ambas evidencias. No adjuntar a una persona mientras la identidad sea ambigua. |
| 4 | Tipo de documento sin equivalencia | 273 | Resolver códigos y rectificaciones comprobadas contra el esquema y los datos actuales. |
| 5 | Otros bloqueos | Menor volumen | Revisar duplicados de documento, fechas, parámetros y dependencias pendientes. |

Los grupos **se superponen** y no se suman. Resolver una equivalencia puede dejar
otro bloqueo. No se promete recuperar los 5.809 como procedimientos plenamente
válidos antes de revisar sus identidades y su contenido.

### 3. Reconciliar identidades y evitar duplicados

- Crear una identificación estable de la fuente: sistema e instancia de origen.
  La clave de correspondencia será `(fuente, tabla, id_origen)`. El hash del
  archivo identifica una entrega de esa fuente, no una fuente nueva en cada
  reenvío. Una revisión del mismo registro guarda una versión, no otro paciente
  o procedimiento.
- Recuperar las equivalencias del plan realmente aplicado y contrastarlas con
  las filas actuales antes de registrarlas. El plan antiguo ya no es ejecutable
  y puede contener equivalencias de filas que finalmente quedaron pendientes.
  Un ID existente por sí solo no demuestra que se importó ese origen.
- Primero resolver correspondencias persistidas. Después, proponer coincidencias
  inequívocas por tipo y número de documento normalizados sin perder ceros ni
  caracteres significativos, con comprobaciones de consistencia adicionales.
  Los nombres sirven para revisión, nunca para una fusión automática.
- La base actual hace único `numero_documento`, sin incluir el tipo. Si el mismo
  número tiene tipos o identidades incompatibles, registrar el conflicto; no
  insertar un duplicado, cambiar la restricción ni modificar el documento para
  forzar la importación.
- Incluir documentos anteriores o rectificados únicamente mediante un historial
  verificable o equivalencia revisada. Conservar siempre el documento vigente
  de la persona actual.
- Respetar eliminaciones lógicas y anulaciones. Un origen ya incorporado cuyo
  destino fue eliminado no se vuelve a crear en una segunda ejecución.
- Para procedimientos sin correspondencia previa, comparar evidencia de examen,
  persona, fecha, referencia y resultados. Dos exámenes iguales el mismo día
  pueden ser repeticiones legítimas: no deduplicar solo por paciente/examen/fecha.
  Los casos ambiguos quedan identificados para conciliación.

### 4. Recuperar el contenido sin contaminar la operación diaria

Separar tres situaciones: procedimiento con equivalencias verificadas,
procedimiento histórico con contenido parcialmente interpretable y registro con
identidad todavía sin resolver. Conservar el original íntegro en todas ellas.

- Incorporar los verificables a la historia mediante órdenes históricas
  identificadas y correspondencias persistentes. No anexarlos a órdenes activas,
  cambiar cantidades de órdenes de producción ni mover procedimientos actuales.
- Conservar valores, fechas originales y su precisión, unidades y referencias
  antiguas cuando existan. No truncar resultados mayores de 255 caracteres,
  rellenar valores ni convertir unidades sin una regla revisada. El esquema
  actual de resultados no admite todos los formatos antiguos; los no
  representables necesitan almacenamiento histórico complementario.
- Un parámetro sin correspondencia no debe perder los demás resultados válidos
  del examen. Conservar el componente sin mapear, identificar la recuperación
  parcial y no presentar el conjunto como un resultado validado completo.
- Un país desconocido no equivale a nacionalidad colombiana. Si falta en una
  persona nueva y el esquema lo exige, conservar el registro en preparación y
  habilitar su representación histórica mediante una adaptación aditiva que
  modele el dato desconocido; no inventar el código para superar la restricción.
- Mostrar el histórico recuperado desde la ficha, con paginación y carga bajo
  demanda. Un caso con identidad ambigua no se adjunta a ninguna ficha hasta
  resolverlo; puede revisarse desde el área administrativa de conciliación.
- Conservar una representación histórica de los resultados: la aplicación actual
  vuelve a calcular referencias con los parámetros y datos actuales del paciente.
  Esa recalculación no debe presentarse como el rango original del examen antiguo.
  Si no hay rango o firma original, indicar su ausencia.
- Mantener el primer PRESTADOR automático para el flujo normal ya acordado.
  La autoría histórica y sus firmas se conservan aparte con su procedencia;
  el profesional predeterminado actual no acredita quién realizó un examen antiguo.
- Las nuevas incorporaciones históricas no entran automáticamente en la cola de
  muestras, tareas de reversión de estados, actualización de defaults, métricas
  operativas, cartera ni nuevos envíos RIPS. Deben existir filtros explícitos de
  origen en cada consulta y job, incluidos los que usan SQL directo.
  Consultar el histórico no equivale a volverlo a facturar o exportar.
- Conservar totales históricos comprobados. Si faltan importes, registrar que son
  desconocidos, sin tasarlos a precios actuales ni crear saldos, abonos, descuentos
  o facturas para completar campos obligatorios. La adaptación del esquema debe
  permitir distinguir desconocido de cero sin romper las órdenes normales.
- Los envíos, CUV, pagos, PDFs bloqueados y registros ya incorporados que hayan
  participado en producción se mantienen intactos. Su conciliación no implica
  volver a emitirlos ni retirar bloqueos.

### 5. Construcción propuesta

| Entrega | Componentes y resultado esperado |
|---|---|
| Inventario y preparación | Reutilizar el lector SQL y las equivalencias comprobadas; inspeccionar formatos sin escribir en producción. Registrar hash, versión de fuente, incidencias y conteos. |
| Trazabilidad aditiva | Nuevas tablas de fuentes, lotes, equivalencias únicas, registros originales/versiones e incidencias. Marcar origen histórico en los registros incorporados y registrar las decisiones por campo. |
| Conciliación | Nuevo servicio y comando propuesto `legacy:conciliar`, con comparación contra producción, correspondencias previas, propuestas de identidad y resumen de cambios sin aplicación. |
| Incorporación | Nuevo servicio y comando propuesto `legacy:incorporar`, con simulación, ejecución por lote, reanudación y registro del resultado de cada origen. No reutilizar la fase de borrado de `ReemplazarOperaciones`. |
| Consulta histórica | Historia paginada, representación de datos parciales, evidencias originales y acceso sujeto a los permisos y sedes actuales. |
| Aislamiento operativo | Ajustes explícitos en dashboard, RIPS, toma de muestras, jobs y cálculo de defaults; pruebas del flujo normal durante y después de importar. |

Los catálogos activos se conservan. Las equivalencias nuevas requieren revisión;
si un concepto solo existe en el sistema antiguo, su definición puede conservarse
en el catálogo histórico sin modificar parámetros usados por producción.

### 6. Ejecutar con producción activa

1. Ensayar en una copia aislada y reciente de producción con el archivo original
   y las equivalencias aplicadas anteriormente. Verificar primero que el respaldo
   puede restaurarse en ese entorno aislado.
2. Implementar migraciones aditivas y desplegar primero el soporte de procedencia
   y los filtros de aislamiento. Después habilitar el importador incremental con
   un interruptor de ejecución y concurrencia limitada.
3. Leer la fuente desde almacenamiento privado, no desde una petición HTTP larga.
   Trabajar con lotes pequeños y transacciones breves, con cursor de reanudación y
   límites de tiempo, memoria y carga de base de datos.
4. Asignar nuevos IDs desde la base de datos; no usar `MAX(id) + id_antiguo`.
   Proteger correspondencias con índices únicos y tratar los reintentos y carreras
   de inserción de manera idempotente.
5. Revalidar cada identidad y versión justo antes de escribir. Si producción creó
   o modificó una persona durante la simulación, reevaluar el registro o dejarlo
   pendiente, sin sobrescribirlo. No exigir que toda la base permanezca inmóvil
   ni tomar un bloqueo global durante la importación.
6. Comenzar con un lote piloto representativo y ampliar gradualmente tras revisar
   conteos, historias y latencia. Pausar exclusivamente el importador si afecta
   a la operación, conservando el trabajo confirmado y su cursor.
7. Revertir por lote solo lo creado por la importación que siga sin modificaciones
   ni dependencias posteriores del flujo normal. Si un registro ya fue usado por
   producción, conciliar su reversión. Restaurar toda una copia antigua sobre una
   aplicación que siguió recibiendo datos perdería las operaciones posteriores y
   no será el mecanismo habitual de reversión.

### 7. Criterios de aceptación y pruebas

- Cero borrados o sustituciones de datos previos por el importador. Mantener IDs,
  relaciones y valores actuales; las diferencias permitidas deben estar descritas
  y atribuidas a una operación de importación concreta.
- Una segunda ejecución del mismo origen no crea personas, órdenes, procedimientos
  ni resultados duplicados. Una entrega posterior actualiza la versión de origen
  sin pisar modificaciones del flujo normal.
- Probar una persona corregida mientras se importa, un documento rectificado, un
  contacto borrado intencionalmente, un paciente eliminado y una identidad dudosa.
- Probar también colisiones de IDs/números, exámenes repetidos legítimos, resultados
  largos o parciales, valores vacíos, fechas incompletas, códigos sin equivalencia
  y fallo después de insertar parte de un lote.
- Los registros importados no introducen referencias huérfanas ni resultados
  asociados a parámetros de otro examen. Los originales permanecen recuperables.
- Las órdenes normales mantienen descuentos, pagos, estado, cola de muestras,
  impresión, bloqueos y RIPS. Incluir una prueba que ejecute los jobs después de
  incorporar el histórico y otra del cálculo de defaults.
- Validar en MySQL aislado las restricciones, concurrencia, reanudación y rollback;
  conservar la suite habitual en SQLite en memoria para las pruebas funcionales.
- Medir por ID de procedimiento de origen, no por suma de incidencias. Cada origen
  debe quedar clasificado como ya conciliado, incorporado completo, incorporado
  parcial o pendiente con causa. Los eliminados previamente permanecen reconocidos
  como conciliados con su situación registrada, sin recrearse.
- Publicar por lote: procedimientos nuevos completos/parciales, ya existentes,
  personas reutilizadas/nuevas, conflictos y pendientes por causa; medir además
  duración, errores y latencia de la aplicación.

La meta es recuperar el máximo verificable de los 5.809 pendientes y reconciliar
el 100 % de los 26.436 orígenes. Conservar un original en preparación no se contará
como recuperación clínica completa. El primer trabajo de mayor rendimiento será
revisar los dos exámenes que afectan a 3.995 pendientes y reutilizar personas
actuales para resolver los bloqueos administrativos antiguos.

## Referencia del reemplazo anterior

El procedimiento siguiente corresponde a la herramienta de reemplazo existente
y al antecedente documentado del 3 de diciembre; no debe usarse como fase de
aplicación del plan incremental anterior.

### Alcance y criterios acordados

El reemplazo anterior sustituyó las operaciones existentes por las operaciones
normalizadas que superaron la validación. Se conservan los catálogos, usuarios, empleados, permisos,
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

### Correspondencias entre modelos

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

### Generar y revisar el plan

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

### Ejecutar el reemplazo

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

### Verificación y recuperación

La herramienta se prueba con registros sintéticos en SQLite, incluyendo protección
de catálogos y contactos administrativos, aislamiento de casos dudosos, rechazo de
planes obsoletos y rollback con datos anteriores. Antes del reemplazo de esta fuente
se ensaya también la importación completa en un MySQL 8.4 aislado con una copia de
la base actual.

El respaldo previo permite recuperar el estado anterior si una revisión posterior
encuentra problemas. Seguir el [manual de restauración](./RESTAURACION_BD.md) para
comprobarlo primero en una base separada. Conservar el volcado original, el mapa,
el plan y los pendientes para poder reconstruir el proceso.

### Resultado del reemplazo del 3 de diciembre de 2026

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
