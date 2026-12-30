# Informe de actualización de deuda técnica

**Fecha de corte:** 2026-12-29  
**Base de código:** `9efff2c5` (`main`, 2026-12-22)  
**Comparación:** checklist revisado el 2026-11-30 y auditoría del 2026-11-29.

## Resumen

Desde la última revisión se mejoró el rendimiento del dashboard, se amplió el flujo de RIPS para procedimientos terminados manualmente y traslado de pendientes, se persistieron abonos/descuentos y se incorporaron herramientas de actualización web e importación de legado. Se agregaron pruebas a esos flujos.

La deuda crítica sigue concentrada en consentimiento y auditoría, el registro efectivo del scheduler, y operaciones reales de correo y respaldos. El dashboard ya no carga todos los procedimientos para sus estadísticas; DT-05 queda parcialmente resuelto hasta cerrar la verificación del listado de personas. No se ejecutaron pruebas como parte de esta actualización: los resultados citados son los que ya constan en el repositorio.

## Cambios verificados

| Frente | Estado observado | Evidencia |
|---|---|---|
| Dashboard (DT-05) | Órdenes paginadas con paciente y conteo de procedimientos; conteos estadísticos agrupados en SQL; carga del resumen separada de la lista. Se agregaron índices. Falta confirmar el alcance de rendimiento del listado de personas. | `app/Services/ResumenDashboard.php`, `app/Http/Controllers/EmpleadoController.php`, `tests/Feature/DashboardPerformanceTest.php`; cambio `9ff6efb3`. |
| RIPS y estados | La exportación admite procedimientos finalizados manualmente sin inventar resultados. Los pendientes pueden moverse a una orden de continuación en una transacción, conservando IDs. | `app/Services/TrasladarPendientesRips.php`, `app/Services/PrepararResponsablesRips.php`, `tests/Feature/TrasladoPendientesRipsTest.php`; cambios `9ee84104`, `820600f5`. |
| Responsables RIPS | Si falta responsable, el sistema asigna el primer empleado con rol prestador a nivel global; no filtra por sede ni por usuario que realiza la acción. Es un riesgo funcional que requiere definir selección/asignación antes de confiar en el dato. | `app/Services/ResponsableProcedimiento.php`, `docs/MANUAL.md` § RIPS. |
| Pagos | Descuento y abono quedan persistidos y se recalculan al cambiar orden/exámenes. El traslado a continuación no copia abonos ni descuentos. | `app/Services/CalcularPagoOrden.php`, `tests/Feature/DescuentoOrdenTest.php`; cambio `bf2fb200`. |
| Legado y respaldos | Hay comandos de normalización/reemplazo y criterios de idempotencia; administración de respaldos ampliada. Eso no acredita una restauración periódica ni una copia fuera del hosting. | `docs/IMPORTACION_LEGADO.md`, `docs/RESTAURACION_BD.md`, `app/Services/RespaldarBaseDeDatos.php`. |
| Despliegue | Existe un panel para preparar/aplicar actualizaciones web y consultar estado. Sigue siendo necesario validar fallos y recuperación en cada tipo de hosting. | `app/Services/ActualizarAplicacionWeb.php`, `docs/DESPLIEGUE_INSTANCIAS.md`, `tests/Feature/Instancias/ActualizacionWebTest.php`. |
| Precios/cotización | El catálogo muestra precios de exámenes y remisiones. La ruta y vista de cotización existen en el código actual; el commit final revirtió componentes y parte del flujo JS. No tratar la cotización como cerrada sin revisar el comportamiento completo. | `app/Http/Controllers/ExamenController.php`, `routes/web.php`, `resources/views/examenes/cotizacion.blade.php`; `9efff2c5`. |
| Permisos | El prestador con permiso puede abrir/gestionar el procedimiento, pero el cambio de estado desde la orden está restringido a administración. | `resources/views/ordenes/show.blade.php`, `tests/Feature/OrdenEdicionReporteTest.php`; cambios de diciembre 7–11. |

## Deuda prioritaria vigente

### Alta

1. **DT-22 — scheduler de reversión.** `routes/console.php` registra defaults mensuales y backup condicional, pero `RevertirEstadoProcedimientos` solo aparece en `app/Console/Kernel.php`. La configuración de arranque usa `routes/console.php`; hay que registrar y comprobar el job en el scheduler efectivo.
2. **AU-05 — autorización de tratamiento de datos.** No existe evidencia persistida ni versión del aviso. La advertencia de interfaz no equivale a autorización ni consentimiento informado.
3. **AU-01/AU-02 — política y cobertura de auditoría.** El monitor y los eventos propios cubren una parte; siguen faltando política de retención y cobertura uniforme de cambios, borrados y cambios de rol.
4. **NT-02 a NT-05 — correo.** `.env.example` usa `MAIL_MAILER=log`; no hay entrega SMTP verificada ni flujo propio de notificación de resultado listo.

### Media

5. **DT-05 — listados.** Dashboard optimizado; falta medir/cerrar el listado de personas y documentar el criterio que acredita ausencia de N+1.
6. **DT-14 — carga de catálogos.** `AdministracionController::caja()` aún compara `Eps` y lee `EPS`; despacha `TestJob` cuando no encuentra varias claves.
7. **DT-18 — enlace de storage.** `public/storage` sigue siendo un symlink absoluto versionado, dependiente de ruta de contenedor.
8. **DT-19 — logos SVG.** `ConstruirReporteResultados::imagenComoDataUri()` acepta PNG/JPEG, no SVG.
9. **DT-20 — registro profesional.** El reporte sigue tomando el documento del primer prestador; falta decisión sobre el dato profesional y su ámbito.
10. **Remisiones/perfiles.** No hay modelo de perfiles; el flujo no cubre todavía resultado externo asociado a remisión. Revisar EX-01 y EX-07/08 antes de considerar completo el ciclo de orden.
11. **Responsable RIPS.** La selección automática del primer prestador global puede asignar un profesional ajeno a la sede/acción. Definir política y UX de selección o validación.
12. **Backups/importación.** Validar copia externa y restauración aislada de forma periódica; el código y los runbooks no sustituyen ese ejercicio operativo.

## Verificación y límites

- Revisión estática de código, historial y documentación hasta `9efff2c5`.
- No se ejecutaron suites ni comandos que modifiquen el entorno.
- No se verificaron SMTP/DNS, cron del hosting, scheduler en producción, copia externa de backups ni restauración real.
- El checklist operativo actualizado está en [CHECKLIST_DEUDA_TECNICA.md](./CHECKLIST_DEUDA_TECNICA.md).

## Siguientes pasos recomendados

1. Integrar DT-22 al scheduler configurado por Laravel y comprobar `schedule:list` y una ejecución controlada.
2. Cerrar política de consentimiento y eventos/retención con el responsable funcional y asesoría correspondiente.
3. Definir asignación del profesional responsable RIPS por sede y validar identificación antes de exportar.
4. Confirmar pruebas y operación de SMTP, backups externos/restauración y despliegue en hosting.
5. Cerrar los pendientes de remisiones y perfil de exámenes y ampliar el flujo de extremo a extremo DT-06.
