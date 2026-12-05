# Manual de DinamyLAB

**Estado documentado:** 2026-11-01 (rama `maloca`, Laravel 13.38, PHP 8.5)
**Propósito:** describir la aplicación que existe hoy: sus flujos principales, la operación, la autorización y los límites conocidos. No certifica que esté lista para producción ni reemplaza la validación clínica, legal o de despliegue.

Documentos relacionados:
- Estado técnico-comercial, costos y riesgos: [ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md](./ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md)
- Entorno local: [ENTORNO_DOCKER_WSL.md](./ENTORNO_DOCKER_WSL.md)
- Despliegue por cliente: [DESPLIEGUE_INSTANCIAS.md](./DESPLIEGUE_INSTANCIAS.md)

---

## 1. Qué es la aplicación

DinamyLAB es una aplicación web para la operación de un laboratorio clínico. Permite administrar personas, registrar órdenes, convertirlas en procedimientos, capturar resultados y consultar su historial. También incluye catálogos (CUPS, CIE-10, exámenes), sedes, pre-registro de citas, convenios, facturación y RIPS.

Está construida con Laravel y vistas Blade, con componentes React montados como islas en páginas concretas; no es una SPA. La interfaz está en español y modela el dominio colombiano, pero tener campos, reportes o formatos no implica certificación regulatoria.

## 2. Arquitectura y aislamiento

- [compose.yaml](../compose.yaml) define los servicios `web` (nginx), `app` (PHP-FPM 8.5), `queue` (worker), `db` (MySQL 8.4) y `vite` (Node 22 + pnpm).
- El modelo de operación es **una instalación y una base de datos por cliente**, cada una con su `.env`, su `storage/` y sus sesiones. No es multi-tenancy dentro de una base compartida.
- El aislamiento entre instancias depende de configurar bien `APP_INSTANCE`, `APP_HOSTS`, `SESSION_COOKIE` y las credenciales de BD. El middleware `EnsureInstance` rechaza con 503 las peticiones a dominios ajenos. No compartir `SESSION_DOMAIN` entre clientes.
- Dentro de una instancia puede haber varias empresas y sedes, pero el control por sede **no es uniforme** (ver §7). No usar una sola instancia para organizaciones distintas.

Diseño de referencia: [superpowers/specs/2026-10-30-multitenant-design.md](./superpowers/specs/2026-10-30-multitenant-design.md).

## 3. Flujo operativo principal

### 3.1 Personas

Persona registra a pacientes, pagadores y acompañantes. Los formularios capturan identificación y contacto, que luego se relacionan con las órdenes.

- El listado web está paginado (25) y tiene búsqueda y filtros. El listado de la API no tiene el mismo comportamiento.
- Desde la ficha se actualizan por separado los nombres, fecha de nacimiento, sexo, teléfonos, dirección, municipio y afiliación mediante rutas `PATCH`. Solo `admin` puede cambiar el tipo o número de documento; el número nuevo debe ser único y cumplir el formato del tipo seleccionado.
- La historia clínica no se edita desde la ficha: se abre el selector de procedimientos terminados para imprimir o guardar el reporte.

### 3.2 Cargador de listas

El cargador interpreta una lista de personas, muestra las coincidencias y deja escoger una para llenar el formulario. Facilita la captura; **no** es una importación masiva que cree todas las personas.

### 3.3 Órdenes y procedimientos

Una orden reúne al paciente, un acompañante opcional y los exámenes solicitados. El flujo valida los campos, comprueba los exámenes, calcula valores según tarifas (convenio+sede → sede → precio base) y genera un procedimiento por examen.

El número de orden es texto. `SugerirNumeroOrden` propone el siguiente por sede y respeta prefijos y ceros a la izquierda.
La orden se marca como completada al terminar, entregar o anular todos sus procedimientos; si se agrega o reabre uno, vuelve a pendiente.
`admin` puede cambiar manualmente el número y el estado de la orden, editarla y eliminarla. `admin` y `prestador` pueden cambiar manualmente el estado de los procedimientos; los estados terminado, entregado y anulado cuentan como finalizados para el progreso.

### 3.4 Resultados e historial

- **Captura por procedimiento** y **por lotes**: `GuardarResultadosLote` y la isla React `ResultadosLote` capturan un examen para varios procedimientos a la vez.
- **Edición auditada**: `ActualizarResultados` valida por tipo de dato (número, fecha, opción), bloquea la fila y guarda en `resultado_cambios` el valor anterior, el valor nuevo, el usuario y una observación obligatoria.
- **Reporte imprimible/PDF**: orden, resultado individual e historia reutilizan el mismo contenido de reporte. La descarga de PDF está protegida por `ver_resultado`; la historia puede abarcar varias órdenes y separa cada orden en una página.
- Después de descargar el PDF de una orden, los resultados que aparecen en él quedan bloqueados para edición.
- El **default de cada parámetro** se recalcula el **día 14 de cada mes a las 03:00, America/Bogota**, en segundo plano. Se usa el histórico no vacío de procedimientos terminados o entregados, excluyendo los eliminados y anulados. Solo se actualiza si un mismo valor representa **más del 80 %** de esos resultados; exactamente 80 %, empates o ausencia de datos conservan el default anterior. Se recortan espacios exteriores y se distinguen mayúsculas, minúsculas y representaciones numéricas distintas. No se impone un mínimo adicional de muestras. La moda debe ser válida para el tipo de dato y, en selectores, pertenecer a las opciones actuales. Se actualiza el valor de captura para usos posteriores; los resultados guardados permanecen intactos.
- Solo `prestador` puede registrar o corregir resultados, y únicamente en una sede a la que pertenece. `admin` y `agente` pueden consultar e imprimir resultados; agente también puede consultar exámenes y descargar RIPS/reportes de su sede, pero no modificarlos.
- La captura normal y la API todavía usan lógica distinta de la de los servicios nuevos.

Como son datos clínicos, confirmar la persona y la orden antes de guardar o entregar resultados. Los valores, unidades y rangos de referencia deben validarlos los responsables del laboratorio.

## 4. Otros módulos

| Módulo | Estado |
|---|---|
| **Citas y pre-registro** | Formulario público, código de confirmación, recepción. El correo de confirmación está pendiente (`TODO` en `PreRegistroCitaController`). Las rutas públicas no tienen rate limiting. |
| **Convenios** | Formulario React montado vía Vite; usa `localStorage` para autocompletar. Probar el envío y la persistencia antes de depender de él. |
| **Facturación** | Hay listado, detalle, medios de pago y resoluciones DIAN. **La creación está bloqueada**: `FacturaController.php:95` tiene un `dd()` antes de guardar. No presentarla como funcional. |
| **RIPS** | Exporta los procedimientos terminados o entregados, incluidos los finalizados manualmente sin resultados capturados. Excluye los anulados, eliminados y los pertenecientes a órdenes eliminadas; los excluidos no reciben marcas de exportación ni CUV. Los procedimientos aún pendientes de muestra, en toma de muestra o en proceso pasan a una orden de continuación `B-`, conservando sus IDs, fechas, resultados parciales y observaciones. La exportación sigue requiriendo la identificación del profesional responsable y los datos del envío. |
| **Catálogos CUPS / CIE-10** | Listados con búsqueda y paginación. |
| **Sedes y usuarios** | Administración y selección de sede, roles con Spatie (ver §7). |

La **Búsqueda avanzada** (`/search`, enlace **Avanzada** junto al buscador) permite buscar pacientes por nombres o apellidos, cada nombre y apellido por separado, documento, correo, teléfono y dirección. Los campos se combinan: deben cumplirse todos los criterios ingresados. La búsqueda de nombres ignora tildes y mayúsculas; **Incluir nombres similares** tolera errores de escritura y variantes fonéticas como `Biviana`, `Viviana` y `Viivana`. Las coincidencias literales aparecen primero y las aproximadas se identifican como **Nombre similar**. Se puede seleccionar **Solo coincidencias literales**. Documento y contactos admiten texto parcial, y los teléfonos se comparan sin espacios ni separadores. La paginación conserva los filtros; abrir la pantalla sin criterios no lista pacientes. El buscador general mantiene sus accesos directos y, si no encuentra un nombre literal ni un examen, muestra los pacientes con nombres cercanos.

Un procedimiento finalizado manualmente participa en RIPS aunque no tenga resultados para imprimir. Al terminar o entregar un procedimiento sin responsable, el sistema asigna automáticamente al primer profesional con rol PRESTADOR registrado en la aplicación (menor ID de empleado), sin filtrar por sede ni por el usuario que realiza el cambio. Los formularios no ofrecen selección de profesional y los responsables ya asignados se conservan. Si no existe un PRESTADOR o al primero le falta identificación, se muestra el motivo y se conserva el estado anterior; no se elige automáticamente al siguiente. La finalización manual registra una marca y no habilita imprimir, incluso si existen datos parciales. Pasar después a entregado conserva esa restricción. Antes de exportar, se puede reabrir y completar por el flujo normal de captura para publicar resultados. No se generan resultados ficticios ni PDF vacíos; un resultado compuesto únicamente por filas vacías tampoco habilita la impresión. El agente puede consultar el estado de esos terminados en la orden y su detalle.

Al generar el RIPS, los procedimientos exportables sin responsable reciben automáticamente ese mismo primer PRESTADOR de la aplicación. La asignación solo abarca la sede y el período enviados, conserva los responsables existentes y se registra en actividad. Si faltan datos de identificación en responsables ya asignados, el formulario muestra la cantidad afectada y enlaces a los primeros 20 procedimientos. La asignación se confirma junto con la exportación: si falla el lote, no se guarda ninguna asignación.

La marca de finalización manual se incorpora con una migración aditiva (`php artisan migrate --force` en producción); no requiere `refresh`. Los registros anteriores se conservan: los terminados sin valores capturados tampoco habilitan impresión. La migración no atribuye un origen manual a resultados históricos con valores, porque no existe información fiable para inferirlo.

Al exportar una orden con pendientes, el traslado mueve los procedimientos originales a `B-` seguido del número de la orden actual, sin duplicarlos. Se actualizan las cantidades de exámenes y el cierre de ambas órdenes. Si el número está reservado, incluso por una orden eliminada, se agrega un sufijo; si ya existe una continuación activa de ese origen, se reutiliza. Otra exportación parcial de la continuación puede generar su propia orden `B-`. La nueva continuación no copia abonos ni descuentos; los pagos y descuentos de la orden de origen permanecen sin cambios. El movimiento y la exportación forman una sola transacción. Las copias `CO-` anteriores mantienen su numeración histórica y no se reconcilian ni eliminan automáticamente.

En RIPS, el campo **Número de factura** puede dejarse vacío: al generar el archivo se asigna el año de Colombia + un consecutivo global de al menos ocho dígitos (por ejemplo, `202600000001`). El consecutivo se comparte entre todas las sedes y no se reinicia al cambiar de año. Si ya existe un número de factura, se puede ingresar manualmente con hasta 20 letras y números; se guarda en mayúsculas, sin espacios exteriores, y se rechaza si ya se usó en otro envío. La asignación automática salta los números reservados manualmente. Esta numeración identifica el envío y no crea una factura en el módulo de facturación.

Cada envío queda registrado en `rips_envios`, vinculado con sus procedimientos, usuario, sede y período. El JSON y el nombre del archivo incluyen el mismo número. Los envíos sin procedimientos exportables se rechazan. El número, el registro y los bloqueos se guardan en una sola transacción: si falla la generación, se revierten. Para habilitar esta función en otra instalación, ejecutar `php artisan migrate`. Los envíos anteriores usaban `numFactura: null` y no tenían registro de numeración; no se les asignan números retroactivamente.

La gestión del **Código Único de Validación (CUV)** tiene su propia sección en **Reportes → CUV, facturas y RIPS** (`/reportes/cuv`). El listado permite buscar por número de factura o CUV y filtrar registros con CUV o pendientes. Cada fila abre un detalle con el código completo, la factura, sede y empresa, el período y responsable del envío RIPS y sus procedimientos, con paginación. Esta información se concentra en esa sección; las vistas de órdenes, procedimientos y resultados conservan su contenido clínico.

En el detalle de una factura pendiente, **Registrar CUV de esta factura** permite pegar el JSON de respuesta recibido del Ministerio. Se comprueba que `NumFactura` corresponda al detalle abierto, se exige `ResultState: true` y un `CodigoUnicoValidacion` de 96 caracteres hexadecimales, conforme al [manual de consumo de la API FEV-RIPS](https://www.minsalud.gov.co/sites/rid/Lists/BibliotecaDigital/RIDE/DE/OT/manual-consumo-api-docker-fev-rips.pdf). Al guardarlo se vuelve al mismo detalle. DinamyLAB genera el archivo RIPS; la transmisión y validación ante el Ministerio se realizan por fuera de esta aplicación.

El CUV se registra una vez en el envío, con fecha y usuario, y todos sus procedimientos enviados mantienen la asociación mediante esa relación. Los procedimientos pendientes y anulados quedan sin CUV: los anulados conservan su bloqueo de exportación, pero no figuran como enviados. Reimportar la misma respuesta conserva el registro original; otro CUV no puede sobrescribirlo ni reutilizarse en otra factura. Los usuarios con `ver_reportes` pueden registrar y consultar CUV de su sede activa; administración tiene alcance global. Solo se guardan los datos del CUV y una auditoría con identificadores y cantidades, no el contenido completo de la respuesta.

## 5. Entorno de desarrollo

La guía completa está en [ENTORNO_DOCKER_WSL.md](./ENTORNO_DOCKER_WSL.md). En resumen:

```bash
cp .env.example .env                     # definir DB_PASSWORD y DB_ROOT_PASSWORD
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose restart queue
```

Abrir `http://localhost:8000`. Vite usa el puerto `5173` y MySQL el `3307`.

- `migrate --seed` carga datos de **demostración**; no usarlo para inicializar producción.
- Los tests usan SQLite en memoria. Lo que dependa de MySQL hay que probarlo también en el contenedor.

## 6. Despliegue

Modelo cPanel: una instalación por cliente con el dominio apuntando a su `public/`, y BD, `.env`, clave y `storage/` propios. Seguir [DESPLIEGUE_INSTANCIAS.md](./DESPLIEGUE_INSTANCIAS.md) y validar el aislamiento antes de cargar datos reales.

Bloqueos antes de dar el despliegue por automatizado:
- `vendor/` no está versionado y [.cpanel.yml](../.cpanel.yml) no instala dependencias. Falta decidir si el hosting ejecuta Composer o si se vuelve a versionar `vendor/`.
- `composer.json` exige PHP `^8.5`. Si el hosting no lo ofrece, bajar a `^8.3`.
- Las migraciones se corren a mano, de forma explícita.
- `.env.example` trae `APP_DEBUG=true`; en producción debe ser `false`.

## 7. Roles, permisos y sedes

### 7.1 Modelo

La aplicación usa `spatie/laravel-permission` sobre `User` (sin `teams`), y además la relación `Empleado`–`Sede` en `empleado_sede`. Son controles distintos:

- Un **permiso** dice qué operación puede ejecutar el usuario.
- La **membresía de sede** dice en qué sede puede operar.
- La **sede activa** guardada en sesión no demuestra por sí sola que el usuario pertenezca a esa sede.

### 7.2 Roles del seeder

[RolesYPermisosSeeder](../database/seeders/RolesYPermisosSeeder.php):

| Rol | Permisos | Observación |
|---|---|---|
| `admin` | Todos los existentes al ejecutar el seeder, excepto `registrar_resultado` y `editar_resultado` | Consulta global; no puede crear ni corregir resultados |
| `prestador` | `ver_persona`, `crear_persona`, `editar_persona`, `eliminar_persona`, `ver_orden`, `crear_orden`, `editar_orden`, `eliminar_orden`, `ver_procedimiento`, `gestionar_procedimiento`, `eliminar_procedimiento`, `ver_resultado`, `registrar_resultado`, `editar_resultado`, `ver_examen`, `editar_descripcion_examen`, `ver_reportes` | Operaciones clínicas limitadas a su sede |
| `agente` | `ver_persona`, `crear_persona`, `editar_persona`, `ver_orden`, `crear_orden`, `editar_orden`, `ver_procedimiento`, `ver_resultado`, `ver_examen`, `ver_reportes` | Consulta resultados, exámenes, reportes y RIPS en sedes donde trabaja; no puede modificarlos |
| `contable` | `ver_facturas` | — |
| `paciente` | Ninguno | El rol existe sin permisos |

`ClienteSeeder` asigna `admin` al administrador del cliente y `DemoSeeder` asigna roles de demostración.

La orden se marca como completada cuando tiene al menos un procedimiento y todos están terminado, entregado o anulado. Si se agrega o reabre un procedimiento, vuelve a pendiente.

### 7.3 Dónde se aplica autorización hoy

1. Las rutas clínicas exigen el permiso de su acción; `ControlSede` limita a prestadores y agentes a su sede.
2. Facturas y convenios exigen `auth`, `verified` y `can:ver_facturas`.
3. Todo el grupo administrativo usa `can:eliminar_persona`: empresas, empleados, sedes, catálogos y `/migracion`.
4. `EmpresaPolicy`, `SedePolicy` y `PreRegistroCitaPolicy` están registradas, pero `SedeController` no las invoca.
5. `SedeController::elegirSede()` verifica la membresía en `empleado_sede` y responde 403 sin cambiar la sesión (C-05, 2026-11-03).
6. `ResultadosController` (web) aplica el control de sede en `show`, `create`, `edit`, `update` y `store`; la consulta y descarga exige `ver_resultado`.
7. Las rutas web, por lotes y API para escribir resultados exigen explícitamente el rol `prestador` y su permiso de acción. También se rechaza al usuario con rol `admin`, incluso si acumula el rol `prestador`.

El control está centralizado en `App\Services\ControlSede` y registra cada denegación en el log (usuario, acción e IDs, sin datos del paciente).
8. `SedePolicy` compara la empresa del empleado, no `empleado_sede`.

### 7.4 Hallazgos priorizados (para backend)

| Prioridad | Hallazgo | Acción esperada |
|---|---|---|
| **Crítico** | `GET /migracion` ejecuta `migrate:fresh --seed` (`routes/web.php:115`) y el rol `prestador` cumple su middleware | Retirar la ruta o moverla a un mecanismo de mantenimiento seguro |
| Alto | `can:eliminar_persona` protege todo el grupo administrativo | Dividir por acción y aprobar una matriz de roles y permisos |
| Medio | `EmpresaPolicyTest` usa nombres de ruta que no existen (`sedes.*` en lugar de `admin.sedes.*`) y un test no tiene aserciones | Corregir la suite |

### 7.5 Batería de pruebas propuesta

Son criterios de aceptación para backend. Cada caso debe comprobar el código de respuesta **y** que no cambiaron ni la base de datos ni la sesión.

| ID | Caso | Resultado esperado |
|---|---|---|
| AUTH-01 | Visitante en una ruta autenticada | Login en web; 401 en API |
| AUTH-02 | Usuario sin verificar en una ruta `verified` | Flujo de verificación |
| PERM-01 | Usuario sin `ver_facturas` pide facturas | 403 |
| PERM-02 | `contable` accede a facturas | Permitido, sin acceso administrativo |
| PERM-03 | `agente` pide facturas | 403 |
| PERM-04 | Usuario sin autorización en una operación administrativa | 403 |
| PERM-05 | `prestador` accede a `/migracion` | La ruta no existe en producción y nunca migra |
| SEDE-01 | Empleado de la sede A elige la sede B | 403; la sesión no cambia. Cubierto en `ControlSedeTest` |
| SEDE-02 | Usuario sin empleado elige una sede | 403. Cubierto en `ControlSedeTest` |
| SEDE-03 | Empleado de la sede A elige la sede A | Éxito; A queda en sesión |
| SEDE-04 | Sede activa A, procedimiento de la sede B | 403; sin cambios |
| SEDE-05 | Usuario no miembro actualiza un resultado | 403; valor e historial iguales |
| SEDE-06 | Sin sede activa al modificar resultados | 403 o redirección controlada |
| SEDE-07 | Usuario no miembro guarda un resultado por POST web | 403. Cubierto en `ControlSedeTest` |
| SEDE-08 | Usuario no miembro guarda un resultado por API | 403. Cubierto en `ControlSedeTest` |
| DATA-01 | Usuario de otra empresa pide un ID directo | Sin acceso ni mutación |
| DATA-02 | Petición denegada con payload | `assertDatabaseHas` con el valor anterior y sin auditoría falsa |

Patrón de ejemplo en Pest (ya se usa en `ResultadosEdicionTest` y `ResultadosLoteTest`):

```php
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

beforeEach(fn () => $this->seed(RolesYPermisosSeeder::class));

it('deniega facturas a un usuario sin el permiso', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('agente');

    $this->actingAs($user)->get(route('facturas'))->assertForbidden();
});
```

Al negar una escritura de resultados:

```php
$response->assertForbidden();
$this->assertDatabaseHas('resultados', ['id' => $resultado->id, 'resultado' => $valorAnterior]);
$this->assertDatabaseCount('resultado_cambios', 0);
```

Orden sugerido:
1. Retirar `/migracion`.
2. Aprobar la matriz de permisos y sembrar todos los permisos.
3. Escribir las pruebas de sede y de escritura de resultados.
4. Hacer que la selección de sede y las escrituras comprueben `empleado_sede`.
5. Corregir `EmpresaPolicyTest`.
6. Ejecutar la regresión en el contenedor.

## 8. Seguridad y datos

- Aislamiento por instalación y BD, más la guarda de hostname. No confundirlo con aislamiento multiempresa dentro de una base compartida.
- No poner datos personales ni clínicos en URLs, logs, ejemplos o capturas.
- Secretos fuera del repositorio; `APP_DEBUG=false` en producción.
- Endpoints públicos de citas sin `throttle`.
- PII en texto plano; las APIs devuelven modelos completos.
- HABEAS DATA: se auditan las ediciones de resultados, pero no los accesos a datos de pacientes.

## 9. Qué está avanzado y qué no

| Área | Estado |
|---|---|
| Personas, órdenes, procedimientos | Flujo principal operativo; faltan pruebas de permisos y errores de extremo a extremo |
| Resultados: captura, lotes, edición auditada | Operativo y con tests; captura web y API sin unificar |
| Reporte de resultados | Imprimible desde el navegador y descargable en PDF |
| Búsqueda y paginación | En todos los listados web principales |
| Aislamiento de clientes | Una instancia y una BD por cliente |
| Edición web de personas | Campos individuales editables desde la ficha; cambios de identificación reservados a `admin` |
| Importación de listas | Selección asistida, no creación masiva |
| Facturas | Creación bloqueada por `dd()` |
| Email / notificaciones | Pendiente |
| Autorización por sede | Parcial; `/migracion` es un riesgo crítico |
| RIPS | Exporta; falta validación normativa |
| Despliegue cPanel | Runbook listo; falta resolver `vendor/` y la versión de PHP del hosting |

## 10. Ejemplos y prototipos

Los archivos listados en [INDEX.md](./INDEX.md#ejemplos-fuera-de-docs) son material ilustrativo. No son rutas de ejecución, contratos API ni código aprobado.
