# Checklist de trabajo y deuda técnica

**Creado:** 2026-11-01 · **Reorganizado:** 2026-11-09 · **Revisado:** 2026-12-29
**Fuentes:** [ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md](./ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md), [MANUAL.md §7](./MANUAL.md#7-roles-permisos-y-sedes), [MATRIZ_ROLES_PERMISOS.md](./MATRIZ_ROLES_PERMISOS.md) y la lista de pendientes del equipo (2026-11-09).

La versión anterior, con el detalle completo de cada ítem cerrado, está en el commit `f48fd679` (`git show f48fd679:docs/CHECKLIST_DEUDA_TECNICA.md`).

## Cómo usarlo

El trabajo se agrupa en **frentes** (ED, OB, EX, IM, NT, AU) y en una lista de **deuda técnica** (DT). Cada fila es un issue. Dentro de cada frente, el orden de las filas es el orden sugerido de ejecución.

| Estado | Significado |
|---|---|
| `[ ]` | Pendiente |
| `[~]` | En curso |
| `[x]` | Hecho |
| `[?]` | Bloqueado por una decisión (ver [Decisiones pendientes](#decisiones-pendientes)) |
| `[O]` | Omitido: no se hará (explicar el motivo) |

**Carril:** `FE` frontend (Blade, React, CSS) · `BE` backend (rutas, controllers, services, modelos, migraciones, tests) · `Infra` hosting y CI · `Decisión` requiere acuerdo del equipo o del responsable funcional.

**Prioridad:** 🔴 bloquea producción o a otro ítem · 🟡 importante · 🟠 menor.

---

## Reglas para trabajar en paralelo sin interferir

1. **Dueño por carpeta.** `FE` toca `resources/js/`, `resources/views/` y `resources/css/`. `BE` toca `app/`, `routes/`, `database/`, `config/` y `tests/`. Si un ítem necesita tocar la carpeta del otro, se avisa en el PR y lo revisa el dueño.
2. **Contrato antes que código.** Cuando un ítem `FE` depende de uno `BE`, el `BE` publica primero el contrato (ruta, payload, respuesta JSON o variables que recibe la vista) en la descripción del issue. El `FE` empieza con datos de ejemplo y conecta cuando el endpoint esté en `main`. Los pares con contrato están marcados con ⇄.
3. **No versionar `public/build/` en las ramas de feature.** El PR #57 subió 25 archivos de build; si ambos lo hacen, `manifest.json` choca en cada merge. Hasta cerrar DT-01: los PR no incluyen `public/build/`, y quien hace el merge a `main` corre `npm run build` y sube un commit `chore: build`.
4. **Archivos compartidos:** `routes/web.php`, `routes/api.php`, `RolesYPermisosSeeder` y los tests son de `BE`. `layouts/app.blade.php` y `layouts/notifications.blade.php` son de `FE`. Un cambio de markup en `FE` que rompa un test (p. ej. `UiNotificationsTest`) se arregla en el mismo PR y lo revisa `BE`.
5. **Ramas cortas:** `feature/fe-<tema>` y `feature/be-<tema>`, un PR por ítem o par de ítems, y rebase sobre `main` a diario.

---

## Revisión 2026-12-29 (progreso desde 2026-11-30)

| Fecha / evidencia | Progreso | Efecto en el checklist |
|---|---|---|
| 2026-12-03, `9ff6efb3` | El dashboard separa el resumen de las órdenes recientes; los conteos se hacen con agregaciones SQL y las órdenes están paginadas. Se agregaron índices y pruebas de rendimiento funcional. | **DT-05** queda parcialmente resuelto: dashboard corregido; verificar y medir por separado el listado de personas. |
| 2026-12-03 a 2026-12-04, `d2097c56`, `5f88b6d7` | Se incorporó importación gradual de legado con normalización/reemplazo, criterios de idempotencia, respaldo y guía de restauración. | Capacidad nueva documentada en [IMPORTACION_LEGADO.md](./IMPORTACION_LEGADO.md); no cierra por sí sola DT-06 ni la prueba de restauración operativa. |
| 2026-12-04, `9ee84104`, `820600f5` | RIPS admite procedimientos finalizados manualmente sin crear resultados ficticios; la exportación traslada pendientes a órdenes de continuación dentro de una transacción y conserva IDs. | Riesgo operativo/documental nuevo: la asignación automática de responsable elige el primer prestador global, sin filtrar por sede ni por usuario. Ver [MANUAL.md](./MANUAL.md). |
| 2026-12-04, `bf2fb200` | Descuentos y abonos se calculan y persisten en la orden, con pruebas del cálculo. | Nueva cobertura financiera; falta integrarla en la prueba completa DT-06. |
| 2026-12-05, `ff3a8677` a `5cdcdb9c` | Se agregó flujo administrativo para preparar/aplicar actualizaciones web y consultar su estado, con documentación y pruebas. | Añadir a la revisión operativa de despliegue por instancia; no sustituye verificar recuperación ante fallo en hosting. |
| 2026-12-05, `8af47bca` | Se amplió la administración de respaldos, errores y pruebas. | Mejora de operación; copia externa y restauración periódica siguen pendientes. |
| 2026-12-07 a `1e1931b3` (2026-12-11) | Se restringió el cambio de estado desde la orden a administración; el prestador conserva acceso a gestionar el procedimiento si tiene permiso. | Aclarar el alcance actual de permisos al mantener la matriz; no habilita al prestador a cambiar estado desde la orden. |
| 2026-12-19 a 2026-12-22, `accddb4d`, `94cb82ef`, `9efff2c5` | Se muestran precios de exámenes/remisiones y se probó una propuesta de cotización; el commit final revirtió parte de esa propuesta. | El listado de precios permanece; no contar la cotización como capacidad completa sin revisar su ruta y comportamiento actuales. |

La revisión se hizo por lectura del código, historial y pruebas ya presentes. No se ejecutaron suites en este corte.

## Revisión 2026-11-29 (progreso desde 2026-11-16)

| Fecha / evidencia | Progreso | Efecto en el checklist |
|---|---|---|
| 2026-11-17, `2d5aeb93` | Se incorporó el monitor administrativo de eventos y registro parcial de accesos a pacientes, consultas y descargas de RIPS, resultados, sesiones y acciones clínicas. | AU-02 y AU-04 avanzan, pero no cubren todos los eventos ni filtros por entidad. |
| 2026-11-17 a 2026-11-29, `66df4cbb`, `9ae7c428`, `3e428e97` | Se reforzaron las vistas de procedimientos y órdenes; el detalle del procedimiento se centra en el estado y la toma de muestra; las acciones de las órdenes dependen del examen, estado y rol. Solo administración elimina procedimientos. | Avance funcional de gestión de muestras y permisos. El aviso de que no se guardan consentimientos confirma que AU-05 sigue pendiente. |
| 2026-11-20 a 2026-11-21, `bd1f35e4`, `ffc7e288` | Firma compuesta y código HMAC de verificación para reportes, con pruebas; contempla varios profesionales y UTF-8. | IM-05 queda hecho; no equivale a firma digital verificable. |
| 2026-11-20 a 2026-11-26, `bace83fd`, `870fe775` | Catálogo de remisiones con CUP, IPS externas y tarifas, además de selección y actualización desde la orden. | EX-07/08 avanzan; no se vincula aún la remisión con un examen ni se adjunta el resultado externo, y el CUP manual no se valida contra `codigo_cups`. |
| 2026-11-23, `f54b0fbd` | Respaldos programados de MySQL, retención configurable y documentación de operación y restauración. | Mejora de infraestructura fuera del backlog original; siguen pendientes la copia externa y la prueba periódica de restauración en cada entorno. |
| 2026-11-28 a 2026-11-29, `16c2eb55`, `72105d8f`, `3e428e97` | Cola y turnos de toma de muestras con prioridad, concurrencia controlada, cambios de estado y pruebas; se ajustaron navegación y permisos por rol. | Progreso funcional verificado; no resuelve los frentes de onboarding ni consentimiento. |

**Hallazgos y estados revisados:**

- **AU-02/AU-04:** existe una tabla propia de eventos y un monitor administrativo con filtros por usuario, actividad y fechas. El registro es parcial: no cubre borrados, cambios de roles ni todos los cambios de estado; no hay política de retención. El monitor no filtra por entidad/recurso.
- **EX-07/EX-08:** además del seguimiento de estados ya registrado, ahora existe catálogo de remisiones, destinos externos y tarifas. Sigue faltando la integración con exámenes y el resultado externo.
- **DT-14:** continúa la discrepancia entre `Cache::has('Eps')` y `Cache::get('EPS')`; el código aún despacha `TestJob` cuando faltan catálogos.
- **DT-16 al corte del 2026-11-29:** el endpoint web enviaba `sexo` directamente en `codSexo` y no había prueba de integración del JSON final. Resuelto en el seguimiento del 2026-11-30; ver [RipsExportTest.php](../tests/Feature/RipsExportTest.php).
- **DT-18:** `public/storage` continúa versionado como enlace simbólico absoluto al contenedor.
- **DT-19/DT-20:** el reporte continúa aceptando solo PNG/JPEG y obtiene «Registro médico» del documento del primer prestador; el SVG y la definición del dato profesional siguen pendientes.
- **DT-21:** el código actual incluye `ANULADO` entre los estados finales para cerrar órdenes. Falta la decisión funcional explícita de D-10; el comentario antiguo sobre que no cerraba la orden ya no describe el código.
- **NT:** `.env.example` usa `MAIL_MAILER=log`; no se verificó entrega SMTP real. No se encontraron notificaciones propias de resultados a pacientes/prestadores. `User` tampoco implementa `MustVerifyEmail`.
- **OB y perfiles:** no hay evidencia de un flujo de onboarding ni de modelo de perfiles de exámenes. Se mantienen pendientes.

Informe detallado: [INFORME_AUDITORIA_DEUDA_TECNICA_2026-11-29.md](./INFORME_AUDITORIA_DEUDA_TECNICA_2026-11-29.md).

Roadmap de la semana: [ROADMAP_SEMANAL_2026-11-30_A_2026-12-06.md](./ROADMAP_SEMANAL_2026-11-30_A_2026-12-06.md).

**Pruebas del corte:** PHP en Docker/SQLite en memoria: 336 pasaron (1.802 aserciones, 58,10 s); JavaScript con `node --test "tests/js/**/*.test.js"`: 38 pasaron, 0 fallaron. El comando `pnpm test` intentó reconciliar `node_modules` y se detuvo por falta de TTY; se ejecutó directamente el script Node definido en `package.json`.

### Seguimiento 2026-11-30

- **DT-03 cerrado:** `EmpresaSeeder` y `DemoSeeder` usan datos sintéticos; se retiraron los datos personales del prestador y las identificaciones fijas del código RIPS legado. El método RIPS de `Api\ResultadosController` no tenía ruta ni consumidores y fue eliminado. La exportación activa obtiene la identificación del obligado de la empresa y la del profesional del empleado asignado; falla con error de validación si esos datos requeridos faltan.
- **DT-16 cerrado:** `POST /reportes/rips` usa `sexo_rips`. `RipsExportTest` compara el JSON completo con casos sintéticos para `M`, `F` e `I`.
- Validación dentro de Docker: `docker compose exec -T app php artisan test --compact tests/Feature/RipsExportTest.php tests/Feature/MonitorActividadTest.php` — 9 pruebas, 78 aserciones.
- **DT-17 cerrado:** `TestCase` valida la configuración efectiva antes de ejecutar `RefreshDatabase` u otros rasgos; acepta únicamente `APP_ENV=testing` y SQLite `:memory:`, sin URL ni conexiones read/write. Una prueba sustituye el default por una conexión MySQL sintética y confirma el rechazo sin crear una conexión.
- Validación dentro de Docker: `docker compose exec -T app php artisan test --compact tests/Feature/TestDatabaseSafetyTest.php` — 1 prueba, 2 aserciones.
- **ED-01 / ED-02 en curso:** `c6513e1c` añade edición por campo desde la ficha (datos personales, documento solo para admin, teléfono por ID, dirección y afiliación). No completa el alcance original: `FormPersona` no está conectado como editor equivalente al alta, los Requests web/API siguen separados, permanece `personas.edidt` y la actualización web anterior aún busca el teléfono por el número nuevo. Evidencia en `PersonaInlineUpdateTest` y `PermissionProfilesTest`.
- **Fecha de atención implementada:** `bd4977a3` inicia el formulario con la fecha de creación de la orden y añade una alerta cuando difiere del día actual; se conserva la fecha ingresada al guardar. Pruebas en `FechasReporteResultadosTest` y `tests/js/fechaProcedimiento.test.js`.
- **AU-05 bloqueado por decisión:** no se encontró aprobación funcional/legal para persistir el consentimiento informado y la autorización de datos con su evidencia y versión. La pantalla solo informa que todavía no se registran; falta acordar la regla antes de implementarla.
- **Operación:** el [informe de workers, colas y automatizaciones](./INFORME_WORKERS_COLAS_CRON_AUTOMATIZACIONES_2026-11-30.md) documenta worker/scheduler locales y confirma DT-14. Añade DT-22: la reconciliación de estados no aparece en el scheduler activo. No acredita SMTP en staging/hosting ni restauración de backups.
- **Validación de esta revisión:** 50 pruebas PHP focalizadas, 420 aserciones, 0 fallos; 40 casos JavaScript, 0 fallos. El servicio `app` estaba detenido: PHP se ejecutó en un contenedor temporal sin dependencias, con SQLite `:memory:` y cachés aisladas. Comandos y alcance en el [seguimiento del roadmap](./ROADMAP_SEMANAL_2026-11-30_A_2026-12-06.md#validación-de-esta-revisión). No se ejecutó la suite PHP completa.

---

## Revisión 2026-11-16 (PR #73 a #77)

| PR | Qué cambió | Efecto en el checklist |
|---|---|---|
| #73 `feature/fe-edicion-resultados` | Edición de resultados con resumen de cambios e historial | Cierra ED-04 y ED-05 en `desarrollo` |
| #74 `be-onebording` | `orden_remisiones.estado` (por defecto «pendiente de muestra», enum `Estado`); `Orden::sincronizarEstado()` cuenta procedimientos **y** remisiones, y `ANULADO` deja de ser estado final. Firmas desde `storage/app/private` (o `private/firmas`), logos desde `storage/app/public/logos`. `ExamenCategoriaSeeder` crea las 4 categorías del JSON de Biotek y vincula los exámenes que existan. Informe [INFORME_EXAMENES_Y_REMISIONES.md](./INFORME_EXAMENES_Y_REMISIONES.md) y listas `resources/utils/listas/examenes.csv` y `remisiones.csv` | EX-07 avanza (estado). Insumo para EX-01/D-01 y para la carga del catálogo de la primera instancia. Ver DT-21 |
| #75 `be-rh-en-persona` | `personas.grupo_sanguineo` y `factor_rh` (nullable) en alta y edición web/API y en `FormPersona`. Casilla «Pendiente por muestra» al crear la orden (`pendiente_muestra`): marcada, exámenes y remisiones nacen `PENDIENTE`; si no, `PROCESO`. `PATCH /ordenes-medicas/{orden}/remisiones/{remision}/estado` (`ordenes.remisiones.estado`, `can:editar_orden` + `ControlSede`) y selector de estado con contador de finalizadas en `ordenes/show`. `telefono` sale de `Persona::$fillable` | EX-08 avanza (lo hizo BE en una vista de FE). ED-01/ED-02: el contrato de persona gana dos campos |
| #76 `be-onbording-biotek` | El reporte muestra «Registro médico» (cédula del primer empleado con cargo `prestador`) en lugar del NIT; `EmpresaSeeder` con los datos de Biotek y logos `014.svg`/`015.svg`; `APP_LOCALE=es`. Se versiona `public/storage` como symlink absoluto y se borran los PNG de logos | Cambia el contrato `$reporte` (`nit` → `registro_medico`). Ver DT-18, DT-19 y DT-20 |
| #77 `be-examenes-grupos` | `GET /api/examenes` incluye `categorias`; `ModalExamenes` permite agregar un examen suelto o todos los de una categoría, sin repetidos y respetando el sexo. Anterior/siguiente entre procedimientos de la misma orden (`Procedimiento::procedimientosAdyacentesEnOrden()`) en `procedimientos/show` y en el reporte | Adelanta EX-05 con categorías como agrupador (sin precio de perfil) |

**Hallazgos de esta revisión:**

- **OB sigue sin empezar.** Pese al nombre de las ramas, #74 y #76 son datos de la instancia Biotek (seeders, logos, catálogo), no el flujo de onboarding. No hay API para editar empresa ni listar sedes/empleados (OB-02) ni endpoint de estado (OB-03).
- **AU sigue sin empezar.** `actualizarEstadoRemision` y los cambios de estado de remisiones no dejan rastro (quién y cuándo), igual que el resto salvo `resultado_cambios`.
- DT-16 sigue abierto: `ProcedimientoController.php:209` envía `$paciente->sexo` en `codSexo`, y `tests/Unit/SexoTest.php` no tiene tests de `aRips()`. `Api\ResultadosController:99` sí usa `sexo_rips`, así que los dos JSON RIPS no coinciden.
- `public/storage` quedó en git como symlink a `/var/www/html/storage/app/public` (ruta del contenedor). Fuera de Docker, o en un hosting con otra ruta, el enlace queda roto y `storage:link` falla porque el archivo ya existe (DT-18).
- El seeder asigna logos SVG, pero `ConstruirReporteResultados::imagenComoDataUri()` solo acepta PNG/JPEG: el reporte y el PDF de Biotek salen **sin logo** (DT-19). El informe del PR ya lo advierte.
- «Registro médico» toma `numero_documento` del primer prestador: es la cédula, no un registro profesional, y con varios bacteriólogos siempre muestra el mismo (DT-20).
- Con `ANULADO` fuera de los estados finales, una orden con un examen anulado nunca se cierra (`terminada` queda `null`) hasta pasarlo a terminado o entregado. El test de `PermissionProfilesTest` lo confirma como comportamiento buscado; falta confirmarlo con el responsable funcional (DT-21).
- Las remisiones siguen sin validar el CUP contra `codigo_cups`, sin `examen_id` y sin adjunto del resultado externo (resto de EX-07).
- `personas/edidt.blade.php` sigue con el nombre errado y `UpdatePersonaRequest` y `ApiUpdatePersonaRequest` siguen separados (ED-02).

**Tests:** en esta revisión no se corrió la suite. El PR #77 reporta 20 pruebas PHP en verde (las de los archivos que tocó). Los PR #74 a #77 agregan tests en `OrdenEdicionReporteTest`, `OrdenesApiTest`, `PersonaGrupoSanguineoTest`, `ExamenCategoriasTest`, `ExamenesPrecioApiTest`, `ResultadosEdicionTest` y `PermissionProfilesTest`.

---

## Revisión 2026-11-12 (PR #64 a #72)

| PR | Qué cambió | Efecto en el checklist |
|---|---|---|
| #64 `be-resultados`, #65 `be-construir-reporte-resultados` | `resultados.show`, `historia_show` y el reporte de la orden usan `ConstruirReporteResultados` y la plantilla `resultados.reporte`; la historia agrupa por orden con salto de página. `show` pasa `$cambios` (historial de `resultado_cambios`) y se muestra en pantalla, oculto al imprimir | IM-03 avanza; ED-05 avanza (el historial ya existe en `show`, falta en `edit`) |
| #66 `be-modelos-service` | Rol `agente`: consulta e imprime resultados y RIPS en sus sedes; solo `prestador` crea o corrige resultados (middleware `EnsurePrestador`); `RevertirEstadoProcedimientos` y `ProcedimientoObserver` | Actualiza [MATRIZ_ROLES_PERMISOS.md](./MATRIZ_ROLES_PERMISOS.md) y MANUAL §7. Afecta ED-04: la edición es solo para `prestador` |
| #67 `fix/resultado` | Corrige el grid de la tabla de resultados | Sin ítem asociado |
| #68 `be-relaciones-rotas` | `Examen::procedimientos()` como `hasMany`; categorías muchos a muchos con `categoria_examen` y migración que conserva las existentes | Cierra EX-02. Adelanta la parte de categorías de D-01 |
| #69, #70 `fix/ocular-remision-resultado` | El reporte (pantalla, impresión y PDF) ya no muestra remisiones ni destinos; el detalle queda en `ordenes/show` para prestador, agente y admin | Cambia el contrato `$reporte` y EX-08 |
| #72 `be-test-one` | Se publica `GET /api/examenes/precio` y sus tests dejan de estar `skipped`; `tarifas` de solo lectura para `ver_examen`; `sedes.show` visible para quien tenga `ver_examen` | Cierra DT-04 |
| `b69f5606` (en #72) | `json_rips` envía `$paciente->sexo` en `codSexo` en lugar de `sexo_rips`; se borran `SexoRipsTest` y los tests de `Sexo::aRips()` | **Posible regresión:** ver DT-16 |

**Hallazgos de esta revisión:**

- ED-03 ya estaba resuelto desde el 2026-11-10 (`27fdf8dc`): catálogo `sexos` (`F`, `I`, `M`), validación `exists:sexos,codigo` en alta, edición API y filtro, y migración que normaliza `personas.sexo`. RIPS se traduce con `Sexo::aRips()` (`M`→`H`, `F`→`M`).
- `b69f5606` deja de usar esa traducción en `ProcedimientoController::json_rips`: un hombre (`M` en la base) sale como `codSexo = M`, que en RIPS significa mujer, y `F` no es un código RIPS válido (DT-16).
- DT-02 ya estaba hecho (`181b2424`, 2026-11-04): no queda el bloque `/migracion` en `routes/web.php`.
- `resultados/show.blade.php` y `resultados/historia_show.blade.php` ya no los usa ningún controller (IM-03).
- `resultados.edit` no recibe el historial ni los límites del rango de referencia (`min`/`max`): sin ellos el FE no puede marcar en vivo un valor nuevo fuera de rango (ED-05).

**Tests (2026-11-12, con ED-04/ED-05):** 202 pasan, 0 fallan, 0 `skipped` en PHP; 36 pasan en JS. Los PR #64 a #72 agregan tests en `OrdenEdicionReporteTest`, `PermissionProfilesTest`, `ExamenCategoriasTest`, `ExamenProcedimientosTest` y `TarifasPermisosTest`.

**Incidente histórico (2026-11-12):** con `bootstrap/cache/config.php`, la configuración cacheada puede prevalecer sobre el SQLite en memoria de `phpunit.xml` y `RefreshDatabase` puede operar contra MySQL. DT-17 agrega un guard en `tests/TestCase.php`: antes de ejecutar rasgos de base de datos, exige entorno `testing`, conexión SQLite y base `:memory:`; cualquier otra configuración aborta el test.

```bash
docker compose exec -T app php artisan test --compact
```

---

## Revisión 2026-11-09

| PR | Qué cambió | Efecto en el checklist |
|---|---|---|
| #55 `fix/tipo-afiliacion` | Corrige los tipos de usuario en `FormPersona.jsx` | Sin ítem asociado |
| #56 `fix/duplicidad-rutas` | Quita `fecha` y `sede_id` de `OrdenStoreRequest`; la sede sale de la sesión autorizada | Refuerza C-05 (control de sede) |
| #57 `feature/remisiones` | Remisiones en el paso 2 de la orden: tabla `orden_remisiones` (CUP, nombre, valor, destino), `OrdenRemision`, cambios en `Api\OrdenController`, `DatosExamenes`, `TablaExamenes` y `ordenes/show`; una orden solo con remisiones no exige datos RIPS. +110 líneas en `OrdenesApiTest` | Nuevos ítems EX-07 y EX-08 (huecos del modelo). Subió `public/build/` (ver regla 3) |

**Hallazgos de esta revisión** (se convierten en ítems abajo):

- `Examen::categoria()` usa `categoria_id`, pero esa columna no existe en `examenes`. La tabla `categorias` tiene `examen_id` y `nombre` único, así que cada categoría solo puede tener un examen. La relación está invertida y rota (EX-02).
- `Examen::procedimiento()` es `belongsTo`, pero `examenes` no tiene `procedimiento_id`; debería ser `hasMany` (EX-02).
- `sexo` acepta valores distintos según el lugar: `H,M,I,F` en el alta y la edición, `M,F,I` en el filtro de `PersonaController::index` (ED-03).
- La edición web de persona (`personas/edidt.blade.php`) solo cubre nombres, fecha de nacimiento, sexo y un teléfono. Ya existe `PUT /api/personas/{id}` (ED-01, ED-02).
- `/administracion/configuracion` (`Setup.jsx`) solo activa o desactiva catálogos RIPS. No hay pantallas para editar la empresa, listar sedes o empleados, ni CRUD de exámenes (frente OB).
- `AdministracionController::caja()` pregunta por `Cache::has('Eps')` pero lee `Cache::get('EPS')` y despacha `TestJob` en cada petición sin caché (DT-14).

**Tests:** en esta revisión no se corrió la suite (la WSL no tiene Docker y el PHP local es 8.2). Último resultado registrado: 118 pasan, 8 `skipped`, 0 fallan (2026-11-05), sin contar los tests nuevos del PR #57.

---

## ED — Edición de persona y de resultados

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[~]` | ED-01 ⇄ ED-02 | FE | Edición de persona con `FormPersona` en modo edición (mismos campos y validación que el alta), contra `GET`/`PUT /api/personas/{id}`. Reemplaza el formulario mínimo actual | `resources/js/components/FormPersona.jsx`, `resources/views/personas/` | 6–8h | 🟡 | 2026-11-30, `c6513e1c`: ficha con edición por campo en Blade, documento solo para admin, teléfono, dirección y afiliación. Falta conectar el editor `FormPersona` con todos los campos del alta y reemplazar el formulario mínimo. `PersonaInlineUpdateTest` verifica el flujo nuevo. |
| `[~]` | ED-02 | BE | `UpdatePersonaRequest` compartido por web y API; al cambiar el teléfono, reemplazar el registro en vez de crear otro; cubrir documento, contacto, dirección y afiliación; renombrar la vista `edidt` → `edit` | `PersonaController`, `Api\PersonaController`, `app/Http/Requests/` | 4–6h | 🟡 | 2026-11-30: `UpdatePersonaFieldRequest` valida los PATCH de ficha; el teléfono por ID se modifica sin duplicarlo. Pendientes: Request compartido con API, paridad del contrato, renombrar `edidt` y corregir la ruta web anterior, que aún busca el teléfono por el número nuevo. Grupo sanguíneo/Rh continúan en los Requests anteriores. |
| `[x]` | ED-03 | BE | Unificar los valores de `sexo` (RIPS usa `H`, `M`, `I`); migrar los registros con `F` si existen | `StorePersonaRequest`, `PersonaController:26,133` | 1–2h | 🟡 | 2026-11-10, `27fdf8dc`: catálogo `sexos` (`F`, `I`, `M`) y traducción a RIPS con `Sexo::aRips()`. Ver DT-16 |
| `[x]` | ED-04 ⇄ ED-05 | FE | Edición de resultados: confirmación con resumen (valor anterior → nuevo) en lugar del `confirm()` nativo, resaltar valores fuera de rango y mostrar el historial de cambios | `resources/views/resultados/edit.blade.php`, `components/parametro-edit` | 4–6h | 🟡 | 2026-11-12, `feature/fe-edicion-resultados`: tabla con valor actual / nuevo valor, filas modificadas resaltadas, aviso ↑/↓ en vivo, barra fija con contador, diálogo `<dialog>` con resumen y motivo, historial plegable, botón "Editar resultado" en el resultado (solo `prestador`) y avisos flash en la plantilla del reporte. Lógica en `lib/edicionResultados.js` (tests JS) |
| `[x]` | ED-05 | BE | Pasar a la vista `edit` el historial de `resultado_cambios` (quién, cuándo, motivo, antes/después) y los límites de referencia de cada parámetro; ampliar `ResultadosEdicionTest` | `ResultadosController::edit()`, `EscogerReferencia::obtenerResultados()` | 2–3h | 🟡 | 2026-11-12: `edit()` pasa `$cambios`; `obtenerResultados()` agrega `referencia_min`/`referencia_max`; `show()` pasa `urlEditar`. 4 tests nuevos en `ResultadosEdicionTest`. Contrato abajo |

**Contrato ED-05 → ED-04 (implementado el 2026-11-12).**

```php
// ResultadosController::edit()
return view('resultados.edit', [
    'procedimiento' => $procedimiento,
    'parametros' => $parametros,                     // EscogerReferencia::obtenerResultados()
    'cambios' => $procedimiento->cambiosResultado,   // igual que en show(): created_at, parametro_nombre,
                                                     // valor_anterior, valor_nuevo, usuario_nombre, observacion
]);

// En cada elemento de $parametros, además de lo que ya trae (es_normal, referencia…):
'referencia_min' => ?float,   // $referencia?->min
'referencia_max' => ?float,   // $referencia?->max
```

## OB — Configuración inicial (onboarding)

Ya existen: `empresa.show` (solo lectura), `admin/sedes` y `admin/empleados` (sin `index`), CRUD de convenios, `TarifasExamenesSede`, CRUD de resoluciones y la activación de catálogos RIPS en `Setup.jsx`.

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[?]` | OB-01 | Decisión | Definir los pasos y el mínimo para operar. Propuesta: Empresa → Sedes → Empleados y roles → Catálogos RIPS → Exámenes y perfiles → Convenios y tarifas → Resolución de facturación (opcional) | — | 2h | 🔴 | Decisión D-02. Bloquea OB-02 a OB-05 |
| `[ ]` | OB-02 ⇄ OB-05 | BE | API faltante: actualizar empresa, listar sedes, listar empleados, asignar sedes (`empleado_sede`) y rol; con los permisos de la matriz y tests | `EmpresaController`, `SedeController`, `EmpleadoController`, `routes/api.php` | 8–12h | 🔴 | |
| `[ ]` | OB-03 | BE | Endpoint de estado del onboarding: qué pasos están completos (hay empresa, al menos una sede, un empleado por sede, exámenes con tarifa…) | nuevo service | 2–4h | 🟡 | `instancia:verificar` solo revisa configuración, no datos |
| `[ ]` | OB-04 ⇄ OB-03 | FE | Asistente por pasos que enlace las pantallas existentes y las nuevas, con el estado de cada paso; llevar al admin al asistente mientras la instancia no esté lista | `resources/js/components/setup/` | 8–10h | 🟡 | Reutilizar el patrón de `StepperOrden` |
| `[ ]` | OB-05 | FE | Pantallas nuevas: editar empresa, listado de sedes y listado/alta de empleados con sedes y rol | `resources/views/admin/`, `resources/js/` | 8–12h | 🟡 | |

## EX — Catálogo de exámenes, perfiles y remisiones

**Cómo está hoy:** `examenes` → `parametros` (con `grupo` en texto para secciones dentro de un examen, p. ej. el hemograma) → `opciones` y `valor_referencias`. No hay forma de agrupar varios exámenes. Las categorías son muchos a muchos con `categoria_examen` desde el PR #68. Las remisiones guardan CUP, nombre, valor y destino como texto libre: el CUP no se valida contra `codigo_cups`, no hay relación con `examenes` ni con tarifas, no hay estado (enviada, recibida) ni resultado, y no salen en el reporte.

**Propuesta para EX-01** (a discutir):

- **Perfil** = agrupador de exámenes con nombre, CUP opcional y precio propio (tarifable como `Examen`). Tablas nuevas `perfiles` y `perfil_examen` (con `posicion`). Al ordenar un perfil se crea un procedimiento por examen, con `perfil_id` para agruparlos en el reporte y cobrar el precio del perfil. Qué exámenes trae cada perfil lo configura cada laboratorio.
- **Categoría** = área del laboratorio (química, hematología…). ~~Nueva columna `examenes.categoria_id`~~ Hecho en el PR #68 como muchos a muchos (`categoria_examen`).
- **Remisión** = un examen puede marcarse como `remitido` con un destino por defecto. `orden_remisiones` gana `examen_id` (opcional), así un perfil puede mezclar exámenes locales y remitidos, y el resultado externo se adjunta (PDF del otro laboratorio) o se transcribe.
- Los seeders y el CRUD usan el **mismo service** para crear exámenes, para que ninguno de los dos deje el modelo a medias.

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[?]` | EX-01 | Decisión + BE | Cerrar el modelo de perfiles, categorías y remisiones (documento corto con el diagrama de tablas) | `docs/` | 3–4h | 🔴 | Decisión D-01. Bloquea EX-03 a EX-08 e IM-01 (agrupación del reporte). Insumo del 2026-11-14: [INFORME_EXAMENES_Y_REMISIONES.md](./INFORME_EXAMENES_Y_REMISIONES.md) (23 exámenes y 25 remisiones de Biotek que faltan en `ExamenSeeder`; frotis vaginal y uretral están en ambas listas) |
| `[x]` | EX-02 | BE | Corregir `Examen::categoria()` y `Examen::procedimiento()` (debe ser `hasMany`), con tests | `app/Models/Examen.php` | 1–2h | 🟡 | 2026-11-12, PR #68: `procedimientos()` `hasMany` y `categorias()` muchos a muchos; `ExamenProcedimientosTest`, `ExamenCategoriasTest`. Diseño en `docs/superpowers/` |
| `[ ]` | EX-03 | BE | Migraciones, modelos y service de perfiles; creación de órdenes con perfiles y precio en `EscogerPrecioExamen` | `database/migrations/`, `app/Models/`, `app/Services/`, `Api\OrdenController` | 10–14h | 🟡 | |
| `[ ]` | EX-04 ⇄ EX-05 | BE | Incluir perfiles en `/api/static-data-for-frontend` e invalidar la caché con `CatalogoObserver` | `FrontendDataController`, `CatalogoObserver` | 2h | 🟡 | Publicar la forma del JSON |
| `[~]` | EX-05 | FE | Elegir perfiles al crear la orden y mostrarlos agrupados (y desplegables) en la tabla de exámenes | `DatosExamenes.jsx`, `ModalExamenes.jsx`, `TablaExamenes.jsx` | 6–8h | 🟡 | 2026-11-15, PR #77: el modal ya agrega todos los exámenes de una categoría. Falta: perfil con precio propio (EX-03) y mostrarlos agrupados en la tabla |
| `[ ]` | EX-06 | BE + FE | CRUD de exámenes (parámetros, valores de referencia, opciones) y de perfiles, como paso del onboarding | `ParametroController`, `resources/js/` | 16–24h | 🟡 | Hoy solo existe `parametros.index`. Partir en issues BE y FE al empezar |
| `[~]` | EX-07 | BE | Remisiones: validar el CUP contra `codigo_cups`, llenar `destino` con el nombre de la sede cuando viene `destino_sede_id`, relación opcional con `examen_id`, estado y adjunto del resultado externo | `Api\OrdenController`, `OrdenRemision`, migración nueva | 6–8h | 🟡 | 2026-11-29: catálogo `Remision`/`IpsExterna`/`ValorRemision`, seeders y precios integrados a órdenes. Falta validar CUP manual contra `codigo_cups`, relacionar con `examen_id` y adjuntar resultado externo. |
| `[~]` | EX-08 ⇄ EX-07 | FE | Seguimiento de remisiones en la orden (estado, cargar el resultado externo) | `ordenes/show.blade.php` | 4–6h | 🟠 | Selector de estado, contador de finalizadas y selección desde el catálogo/tarifas. Falta cargar o consultar el resultado externo; revisar accesibilidad al completar esa parte. |

## IM — Impresión y PDF de resultados

**Cómo está hoy:** `resultados/show.blade.php` se imprime desde el navegador con las variantes `print:` de Tailwind; la tabla repite el encabezado por página con `<thead>` y el pie usa `position: absolute`. DomPDF 3.1 está instalado y sin uso.

**Recomendación:** una sola plantilla Blade del reporte, maquetada con **tablas y CSS propio en `<style>`**, que sirva para la vista previa en el navegador y para el PDF de DomPDF. DomPDF no soporta flex ni grid, y Tailwind depende de ellos, así que esa plantilla no usa clases de Tailwind. Reglas de paginación:

- Cada examen va en su propio bloque con `page-break-inside: avoid`; un examen nunca queda partido salvo que no quepa en una página.
- Si un examen no cabe (hemograma completo, perfiles grandes), se parte entre grupos de parámetros y se repite el título con "(continuación)".
- Encabezado (logo, datos del paciente y de la orden) y pie (firma, página X de Y) con `position: fixed`, que DomPDF repite en cada página.
- Probar con el examen más largo y con una orden de 10 o más exámenes.

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[x]` | IM-01 ⇄ IM-02 | BE | Service que arma los datos del reporte (paciente, orden, exámenes agrupados, resultados con referencia, firmas, remisiones) y ruta `GET /resultados/orden/{orden}/pdf` con permiso, `ControlSede` y registro de generación | `app/Services/ConstruirReporteResultados.php`, `ResultadosController`, `routes/web.php` | 6–8h | 🔴 | 2026-11-11: PDF de una orden con la plantilla IM-02; registra usuario/orden/sede/cantidad de exámenes en el log. Las firmas no están en git: copiar a mano en cada instancia. Desde el PR #74 van en `storage/app/private` (o `private/firmas`) y los logos en `storage/app/public/logos`; solo PNG/JPEG (DT-19) |
| `[x]` | IM-02 | FE | Plantilla `resultados/reporte.blade.php` en tablas con CSS compatible con DomPDF y las reglas de paginación | `resources/views/resultados/` | 8–10h | 🔴 | 2026-11-10: `reporte.blade.php`, `reporte/_examen`, `reporte/_parametro` y datos ficticios en `reporte/ejemplo.php`. Sirve para una orden, un examen o varios de distintas órdenes (historia). Contrato `$reporte` abajo |
| `[~]` | IM-03 | FE | Botones "Descargar PDF" e "Imprimir" en el resultado y en la orden; migrar `resultados/show` y `resultados/historia_show` a `resultados.reporte`; retirar el layout `print:` de Tailwind cuando el PDF esté validado | `resultados/show.blade.php`, `resultados/historia_show.blade.php`, `ordenes/show.blade.php` | 3–4h | 🟡 | Decisión D-05 (imprimir solo algunos exámenes; `historia_show` ya lo hace). 2026-11-12: `show` y `historia_show` ya renderizan `resultados.reporte` con "Imprimir" (PR #64/#65) y la orden tiene "Descargar reporte PDF". Falta: PDF desde `show` e historia, y borrar las vistas sin uso `resultados/show.blade.php` y `historia_show.blade.php` |
| `[x]` | IM-04 | BE | Tests: el PDF se genera (200 y `application/pdf`) y respeta la sede y los permisos | `tests/Feature/` | 2h | 🟡 | `OrdenEdicionReporteTest`: descarga, sede no autorizada y usuario sin permiso |
| `[x]` | IM-05 | BE + FE | Firma compuesta con marca de agua y código de verificación reproducible; una firma por hoja en el caso normal | `app/Services/FirmaReporte.php`, `app/Services/CodigoVerificacionReporte.php`, `ConstruirReporteResultados`, `resources/views/resultados/` | 6–8h | 🟠 | 2026-11-20: la firma se aplana sobre blanco con GD y lleva la marca `ORDEN/HISTORIA · documento · código`; el código es un HMAC-SHA256 de 12 hex del contenido clínico. Con un solo profesional va en el pie fijo (una por hoja del PDF); con varios, al cierre de cada grupo consecutivo. Deterrente, no firma digital verificable. Clave: `REPORTE_VERIFICACION_KEY` o `APP_KEY` |

**Contrato `$reporte` (IM-01 ⇄ IM-02, propuesto por FE el 2026-11-10).** La plantilla recibe `$reporte` y `$enPdf`; sin `$reporte` usa `resources/views/resultados/reporte/ejemplo.php`.

```php
$reporte = [
    'laboratorio' => [
        'razon_social', 'sede',
        'registro_medico' => ?string,    // PR #76, reemplaza 'nit': cédula del primer prestador (DT-20); si falta, no se muestra
        'telefonos' => ['...'],          // todos los de la sede
        'direccion',
        'email' => ?string,              // de la sede o, si no tiene, de la empresa
        'logo_src' => ?string,           // data URI (DomPDF no descarga asset() sin isRemoteEnabled)
    ],
    'paciente' => ['nombre', 'documento', 'sexo', 'edad', 'fecha_nacimiento'], // sexo en texto: Masculino/Femenino/Indeterminado
    'orden' => ['numero', 'fecha_atencion'] | null,  // null cuando el reporte mezcla órdenes (historia)
    'fecha_emision', 'total_examenes',
    'codigo_verificacion' => 'XXXX-XXXX-XXXX',
    'firma' => ['src' => ?string, 'nombre', 'documento'] | null, // firma en pie (un solo profesional)
    'examenes' => [[
        'nombre', 'orden_numero', 'fecha_validacion',
        'cierra_grupo' => bool,          // varios profesionales: firma al cerrar el grupo
        'bacteriologo' => ['nombre', 'documento', 'firma_src' => ?string], // data URI; null salvo cierre de grupo
        'grupos' => [[
            'nombre' => ?string,         // Parametro::grupo; null para parámetros sin grupo
            'parametros' => [[
                'nombre', 'metodo' => ?string, 'resultado', 'unidades', 'referencia',
                'fuera_de_rango' => bool, 'tipo' => 'valor' | 'texto', // texto = textarea/observaciones, a todo el ancho
            ]],
        ]],
    ]],
    // 'remisiones' se retiró del reporte en el PR #69/#70
];
```

Notas para el BE:

- Un solo service que arme `$reporte` desde una lista de procedimientos, para IM-01 (orden completa) y luego para `show` y `historia_show` (IM-03). Partir de `EscogerReferencia::obtenerResultados()`, agrupando los parámetros por `grupo` en orden de `posicion` y pasando `es_normal` a `fuera_de_rango`.
- Render: `Pdf::loadView('resultados.reporte', ['reporte' => $reporte, 'enPdf' => true])->setPaper('letter')`.
- La plantilla usa Helvetica (fuente base de PDF, Latin-1): tildes, ñ, µ y ³ salen bien; caracteres como ≤, ≥ o ⁶ no. Si los catálogos los tienen, cambiar a DejaVu Sans.
- El pie muestra "Página N". Para "Página N de M", DomPDF necesita `$pdf->getDomPDF()->getCanvas()->page_text(...)` con `{PAGE_NUM}` y `{PAGE_COUNT}` desde el controller (`counter(pages)` no existe en DomPDF); si se hace, avisar a FE para quitar el número del HTML.
- Paginación: un examen nunca se parte salvo que no quepa en una página; entonces se parte entre grupos (y, como último recurso, por filas) con "(continuación)". Con un solo profesional la firma va en el pie fijo (una por hoja del PDF) y el bloque no reserva espacio para ella; con varios, cada grupo consecutivo firma en su último trozo y el cierre se calcula dentro de cada orden (una historia con órdenes intercaladas no deja secciones sin firma).
- La marca de agua de la firma y el código del pie se calculan sobre el contenido clínico; recalcular el código no depende de la fecha de emisión ni de las imágenes. El código identifica el documento generado: la vista de un examen suelto y el PDF de la orden pueden tener códigos distintos porque su contenido es distinto. La clave se configura en `REPORTE_VERIFICACION_KEY` (si falta, se usa `APP_KEY`).
- En el navegador (`$enPdf = false`) el encabezado y el pie salen una vez por documento: Chrome no repite bien los `position: fixed` al imprimir. El encabezado y la firma en cada página son del PDF.

## NT — Notificaciones (toasts y correo)

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[x]` | NT-01 | FE | Toasts en lugar de los avisos fijos del encabezado: un solo módulo para los flash de Blade (`success`, `error`, `warning`, `info`) y para las islas React (función `toast()` o evento en `window`). Mantener `role` y `aria-live`; los errores de validación siguen junto a cada campo; los errores no se cierran solos | `layouts/notifications.blade.php`, `resources/js/` | 4–6h | 🟡 | 2026-11-09: módulo propio (`lib/toast.js`, `lib/toastDom.js`, `components/toast`); migrados los flash de Blade, `ExamenDetail`, `FormPersona`, `CrearOrdenComponent` y `TarifasExamenesSede`. `UiNotificationsTest` ampliado |
| `[~]` | NT-02 | Infra | Un mailer para 2 instancias con 1 repo: **sí se puede.** El código es el mismo y cada instancia tiene su `.env` con `MAIL_*`; pueden compartir la cuenta SMTP o el proveedor y cambiar `MAIL_FROM_NAME`. Falta comprobar: SPF, DKIM y DMARC del dominio remitente, límite de envíos por hora del hosting (se comparte), y operación de colas en hosting (`QUEUE_CONNECTION=database`; worker persistente o cron con `queue:work --stop-when-empty`) | `.env.example`, `DESPLIEGUE_INSTANCIAS.md` | 3–4h | 🟡 | 2026-11-30: el informe operativo documenta worker y scheduler Docker locales; al revisar el roadmap los servicios estaban detenidos. `.env.example` conserva `MAIL_MAILER=log`. Siguen pendientes SMTP/DNS, entrega en staging y operación en hosting; D-03 sin resolver. |
| `[?]` | NT-03 | Decisión | Qué se notifica y a quién. Propuesta: "resultados listos" al paciente, con un enlace firmado y con vencimiento al PDF; sin datos clínicos en el asunto ni en el cuerpo, sin adjuntos | — | 1h | 🟡 | Decisión D-03. Depende de IM-01 |
| `[ ]` | NT-04 | BE | Notification y Mailable, ruta firmada de descarga, cola y tests con `Mail::fake()` | `app/Notifications/`, `routes/web.php` | 8–10h | 🟡 | Antes C-08. WhatsApp queda para una fase posterior |
| `[ ]` | NT-05 ⇄ NT-04 | FE | Maqueta del correo (plantilla Markdown de Laravel con la marca de la instancia) | `resources/views/mail/` | 2–3h | 🟠 | |

## AU — Auditoría, bitácora y Habeas Data

**Cómo está hoy (2026-11-30):** además de `resultado_cambios`, existe `eventos_actividad` y un monitor administrativo. Se registran parcialmente sesiones, lecturas de historias, exportaciones RIPS, cambios de pacientes/órdenes/resultados y turnos. Faltan cobertura completa, filtro por entidad, política de retención y canal común (AU-01 a AU-04).

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[?]` | AU-01 | Decisión | Política de auditoría y seguridad: eventos que se registran (crear, editar y borrar persona, orden y resultado; ver y descargar reportes; exportar RIPS; inicio de sesión y fallos; cambios de rol), cuánto tiempo se guardan y quién los consulta | `docs/` | 3–4h | 🔴 | Decisión D-04. Marco: Ley 1581 de 2012, Decreto 1377 de 2013 y Resolución 1995 de 1999 (historia clínica). Validar con asesoría legal |
| `[~]` | AU-02 | BE | Registro de auditoría: usuario, acción, entidad, ID, sede, IP y fecha, más los cambios sin PII en claro. Eventos de modelo por trait u observer; lecturas por middleware | migración nueva, `app/` | 10–14h | 🔴 | 2026-11-17: se implementó tabla propia `eventos_actividad` y registro de eventos parciales (sesiones, pacientes, órdenes, resultados, accesos a historia/RIPS, descargas y turnos). Faltan borrados, cambios de rol, algunos cambios de estado, política de retención y definición completa de eventos. |
| `[ ]` | AU-03 | BE | Canal de log `auditoria` y formato común en los `Log::` existentes; revisar que ninguno escriba PII | `config/logging.php`, `app/` | 2–3h | 🟡 | |
| `[~]` | AU-04 ⇄ AU-02 | FE | Bitácora para el admin con filtros por usuario, fecha y entidad | `resources/views/admin/` | 6–8h | 🟡 | 2026-11-17: monitor `/admin/actividad` para admin, con filtros por usuario, evento y fecha. Falta filtro por entidad/recurso y depende de completar AU-02. |
| `[?]` | AU-05 | BE + FE | Persistir la autorización de tratamiento de datos y la evidencia/versión acordadas; distinguirla del consentimiento informado por procedimiento | `personas`, `FormPersona.jsx`, procedimientos | 4–6h | 🔴 | 2026-11-30: bloqueado por aprobación funcional/legal sobre finalidad, sujeto, texto/versionado, momento, evidencia y conducta sin autorización. No se encontró persistencia; el aviso actual no acredita consentimiento. Ver AU-01 y el roadmap semanal. |
| `[ ]` | AU-06 | FE | Páginas de política de privacidad y de seguridad | `resources/views/` | 2h | 🟡 | El texto lo entrega el responsable funcional |
| `[ ]` | AU-07 | BE | API Resources para no devolver modelos Eloquent completos (reduce la PII expuesta) | `app/Http/Controllers/Api/` | 8–12h | 🟡 | Antes M-09 |
| `[ ]` | AU-08 | BE | Cifrado en reposo de la PII de pacientes | `personas`, contactos | Por estimar | 🟠 | Antes M-11. Evaluar después de AU-01 |

## DT — Deuda técnica

| Estado | ID | Carril | Issue | Ubicación | Esfuerzo | Prio | Notas |
|---|---|---|---|---|---|---|---|
| `[~]` | DT-01 | Infra | Spike S0: ¿el hosting ejecuta Composer y npm? ¿Qué versión de PHP ofrece? De eso depende si se versionan `vendor/` y `public/build/` | `composer.json`, `.cpanel.yml` | 2–4h | 🔴 | Antes C-04. Ver regla 3 |
| `[x]` | DT-02 | BE | Borrar el bloque comentado de la ruta `/migracion` | `routes/web.php:28-35` | 0.5h | 🟠 | Hecho en `181b2424` (2026-11-04); se marcó en la revisión del 2026-11-12 |
| `[x]` | DT-03 | BE | Quitar cédulas de profesionales de `EmpresaSeeder` y valores de identificación por defecto de `json_rips` | `EmpresaSeeder`, `DemoSeeder`, `ProcedimientoController`, `Api\ResultadosController` | 1h | 🟡 | 2026-11-30: seeders sintéticos, método legado sin consumidores retirado e identificaciones RIPS derivadas de empresa/profesional configurados. |
| `[ ]` | DT-14 | BE | `caja()`: clave de caché `Eps`/`EPS` inconsistente y `TestJob` en cada petición sin caché | `AdministracionController.php:14-40` | 1h | 🟠 | 2026-11-30: confirmado por el informe operativo; unificar claves y evitar despachos repetidos. Sin corrección verificada. |
| `[x]` | DT-04 | BE | `Api\ExamenesController::obtenerPrecio`: publicar la ruta o borrar el método y sus 8 tests `skipped` | `ExamenesPrecioApiTest` | 1–2h | 🟠 | 2026-11-12, PR #72: ruta `GET /api/examenes/precio` publicada y tests activos |
| `[~]` | DT-05 | BE | Quitar N+1 del dashboard y del listado de personas | `EmpleadoController::dashboard()`, `Api\ListaPersonasController` | 6–10h | 🟡 | 2026-12-03: `ResumenDashboard` calcula conteos en SQL y pagina órdenes con paciente y conteo de procedimientos. Pendiente verificar/medir el listado de personas; no marcar cerrado hasta cubrir ambos alcances. |
| `[ ]` | DT-06 | BE | Test de extremo a extremo: orden (con perfil y remisión) → procedimiento → resultado → PDF | `tests/Feature/` | 10–14h | 🔴 | Antes I-08. Completar a medida que cierren EX e IM |
| `[ ]` | DT-07 | BE + FE | Una sola fuente de verdad para la sede activa (hoy sesión PHP y estado de React) | `resources/js/`, `SedeController` | 3–4h | 🟡 | Resto de M-07 (la caché ya está) |
| `[?]` | DT-08 | Decisión | Cargador de listas: ¿selección asistida (actual) o importación masiva real? | `ParseadorListaPersonas` | Decisión + 6–10h | 🟡 | Antes I-07. La propuesta comercial ofrece "carga masiva" |
| `[ ]` | DT-09 | BE | Validar `OpcionController` y `TributoController` | | 1–2h | 🟠 | Antes M-03 |
| `[ ]` | DT-10 | BE | País "170" y valores fijos (tipos de tarifa, vencimiento de 30 días) a constantes o configuración | `GuardarPersona`, `EscogerPrecioExamen`, `FacturaController:92` | 3–5h | 🟠 | Antes M-04 y M-05 |
| `[ ]` | DT-11 | BE | Transacciones en las operaciones masivas | `ListaPersonasController`, `ReprocesarController` | 2–4h | 🟠 | Antes M-06 |
| `[ ]` | DT-12 | BE | Validación con Form Requests en lugar de inline | Controllers | 4–8h | 🟠 | Antes M-08. Avanza con ED-02 |
| `[ ]` | DT-13 | BE | Lógica de controllers a services y unificar web/API (persona, orden, resultados) | 75 controllers | Continuo | 🟠 | Antes I-09 e I-10. Hacerlo al tocar cada módulo |
| `[x]` | DT-16 | BE | Exportar `sexo_rips` (`H`/`M`/`I`) y verificar el JSON RIPS completo | `ProcedimientoController.php`, `tests/Feature/RipsExportTest.php` | 0.5–1h | 🔴 | 2026-11-30: prueba de integración compara la respuesta completa con datos sintéticos y valida los tres mapeos. |
| `[x]` | DT-17 | Infra | Evitar que los tests corran contra MySQL cuando hay caché de configuración | `tests/TestCase.php`, `tests/Feature/TestDatabaseSafetyTest.php` | 1h | 🔴 | 2026-11-30: valida el entorno y la conexión efectiva antes de los rasgos de BD; prueba fail-fast con MySQL sintético. Se documenta el comando Docker habitual. |
| `[ ]` | DT-18 | Infra | Sacar `public/storage` de git (symlink absoluto a `/var/www/html/...`) y crearlo con `php artisan storage:link` en cada entorno; agregarlo a `.gitignore` y a `DESPLIEGUE_INSTANCIAS.md` | `public/storage`, `.gitignore` | 0.5h | 🟡 | 2026-11-29: el enlace absoluto sigue versionado y no está ignorado. |
| `[ ]` | DT-19 | BE | Logos SVG en el reporte: convertir `014.svg`/`015.svg` a PNG o aceptar SVG en `imagenComoDataUri()` (DomPDF los dibuja con limitaciones) | `ConstruirReporteResultados`, `storage/app/public/logos/` | 1–2h | 🟡 | 2026-11-29: el helper aún acepta solo MIME PNG/JPEG; los SVG no se incluyen como logo en el PDF. |
| `[?]` | DT-20 | Decisión + BE | «Registro médico» en el reporte: hoy es la cédula del primer `prestador`. Definir si es el registro profesional (campo nuevo en `empleados`), de quién (¿el bacteriólogo que valida cada examen, que ya sale en la firma?) y si va por sede | `ConstruirReporteResultados::datosSede()` | 1–2h | 🟡 | 2026-11-29: el reporte sigue leyendo `numero_documento` del primer empleado prestador. Decisión D-09 pendiente. |
| `[?]` | DT-21 | Decisión | Definir si `ANULADO` debe contar como estado final al sincronizar el cierre de una orden | `Orden::sincronizarEstado()` | 0.5h | 🟠 | 2026-11-29: el código actual cuenta `ANULADO` como final y hay pruebas de cierre; falta confirmación funcional de D-10. |
| `[ ]` | DT-22 | BE / Infra | Registrar `RevertirEstadoProcedimientos` en el scheduler efectivo y verificar que aparezca una sola vez; probar el registro y una ejecución controlada | `routes/console.php`, `bootstrap/app.php`, `app/Console/Kernel.php`, `tests/Feature/` | Por estimar | 🔴 | 2026-11-30: el informe operativo encontró solo `db:backup` en `schedule:list`; el Kernel propio no está conectado al arranque activo. Las pruebas directas de `handle()` no validan la programación. Pendiente de priorización; no implementado en esta revisión. |
| `[ ]` | DT-15 | BE + FE | Migrar la autenticación de Breeze a Fortify | `routes/auth.php` | 8–12h | 🟠 | Antes M-10. Opcional |

---

## Decisiones pendientes

| ID | Decisión | Bloquea | Quién |
|---|---|---|---|
| D-01 | Modelo de perfiles, categorías y remisiones (propuesta en EX) | EX-01 a EX-08, IM-01 | Ambos + responsable funcional |
| D-02 | Pasos y mínimo del onboarding | OB-01 a OB-05 | Ambos |
| D-03 | Qué se notifica por correo y a quién | NT-03, NT-04 | Responsable funcional |
| D-04 | Política de auditoría y retención | AU-01, AU-02, AU-08 | Responsable funcional + legal |
| D-05 | ¿Se imprimen solo algunos exámenes de una orden? | IM-03 | Responsable funcional |
| D-06 | ~~Valores válidos de `sexo`~~ **Resuelta 2026-11-10: catálogo `sexos` con `F`, `I`, `M`** | ED-03 | BE |
| D-07 | ~~Toasts: librería o módulo propio~~ **Resuelta 2026-11-09: módulo propio** | NT-01 | Ambos |
| D-08 | Auditoría: `spatie/laravel-activitylog` o tabla propia | AU-02 | Ambos; la implementación actual usa tabla propia, falta formalizar alcance y retención |
| D-09 | Qué es el «Registro médico» del reporte y de dónde sale | DT-20 | Responsable funcional |
| D-10 | ¿Un examen o remisión anulado impide cerrar la orden? | DT-21 | Responsable funcional |

---

## Reparto sugerido

`FE` y `BE` trabajan en paralelo en cada iteración; ⇄ marca los pares donde el `BE` entrega el contrato al inicio de la iteración.

**Iteración 1: lo que no espera decisiones**

| FE | BE |
|---|---|
| NT-01 toasts | ED-02 Form Request de persona (contrato para ED-01) |
| ED-01 edición de persona | ED-05 historial de resultados (contrato para ED-04) |
| ED-04 edición de resultados | EX-02 relaciones rotas · DT-02 · DT-03 · DT-14 |
| IM-02 plantilla del reporte con datos de ejemplo | IM-01 service y ruta del PDF (contrato `$reporte` el primer día) |
| | DT-01 y NT-02: spike de hosting y correo |

En paralelo, juntos: cerrar D-01, D-02, D-06 y D-07; formalizar la decisión de implementación y alcance de D-08; y pedir al responsable funcional D-03, D-04 y D-05.

**Iteración 2: perfiles, PDF y onboarding**

| FE | BE |
|---|---|
| IM-03 botones de PDF e impresión | IM-04 tests del PDF |
| EX-05 perfiles en la orden | EX-03 y EX-04 perfiles |
| OB-04 asistente · OB-05 pantallas | OB-02 API de onboarding · OB-03 estado |

**Iteración 3: auditoría, correo y remisiones**

| FE | BE |
|---|---|
| AU-04 bitácora · AU-06 políticas | AU-02 y AU-03 auditoría |
| AU-05 aviso de datos (FE) | AU-05 aviso de datos (BE) |
| NT-05 plantilla de correo | NT-04 envío de correo |
| EX-08 seguimiento de remisiones | EX-07 remisiones |
| EX-06 CRUD de exámenes (FE) | EX-06 CRUD de exámenes (BE) · DT-06 test de extremo a extremo |

Después: el resto de DT y AU-07, AU-08.

---

## Archivo

### Cerrados

| ID | Issue | Cierre |
|---|---|---|
| C-01 | Retirar `GET /migracion` | 2026-11-03, `e9d2e1fd`. Queda el bloque comentado (DT-02) |
| C-03 | Sacar del repo y del historial los datos reales de pacientes | 2026-11-05, `git filter-repo` y force push; GitHub Support purgó `refs/pull/*`. Todo clon anterior al 2026-11-05 tiene los datos y no se debe usar |
| C-05 | Control de sede en `elegirSede()`, `store` de resultados (web y API) y órdenes | 2026-11-03/04, `ControlSede`, PR #52; reforzado en #56 |
| C-09 | Endpoints públicos de citas | 2026-11-03, módulo retirado; migración `drop_pre_registros_citas_table` |
| C-10 | Credenciales y datos de prestadores en `rips()` | 2026-11-05, métodos eliminados y contraseñas rotadas. Quedan cédulas en seeders (DT-03) |
| I-01 | CI en `main` | Hecho |
| I-02 | Fallas de tests (factories, `HasFactory`, header) | 2026-11-03 |
| I-03 | Matriz de roles y permisos | 2026-11-04, PR #52. `SedePolicy` sigue sin invocarse |
| I-06 | Edición web de persona (`edit`, `update`, `destroy`) | 2026-11-04, PR #52. Lo que falta pasa a ED-01 y ED-02 |
| M-01 | `Empleado->nombre()` sin `return` | 2026-11-03 |
| M-02 | `EmpresaPolicyTest` alineado con las rutas | 2026-11-04, PR #52 |
| M-12 | Tablas de referencia RIPS del merge `conciliador` | 2026-11-05: se borraron 12 tablas sin uso, quedan 28 |

### Omitidos y reabiertos

| ID | Issue | Estado |
|---|---|---|
| C-02 | `APP_DEBUG=false` en producción y verificación en `instancia:verificar` | Omitido |
| C-06 | Terminar la creación de facturas | Omitido para el MVP |
| C-07 | PDF del reporte en servidor | **Reabierto** como frente IM (2026-11-09) |
| C-08 | Notificaciones por correo | Pasa a NT-02 a NT-05 |
| I-04, M-09, M-11 | Auditoría, API Resources, cifrado | Pasan a AU-02, AU-07, AU-08 |

Al reabrir C-07 y agregar los frentes OB, EX, NT y AU cambian las horas y el alcance de la propuesta: actualizar §13 y §14 de [ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md](./ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md).
