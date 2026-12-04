# Informe de auditoría de deuda técnica

**Fecha de corte:** 2026-11-29  
**Base de comparación:** revisión del checklist del 2026-11-16 (PR #73 a #77).  
**Código revisado hasta:** `3e428e97` (`peromiso y vistas`, 2026-11-29).

**Seguimiento 2026-11-30:** DT-16 y DT-03 se cerraron después del corte. La exportación activa usa `sexo_rips` y cuenta con una prueba de integración del JSON RIPS completo. Los seeders de demostración ahora usan datos sintéticos; el método RIPS legado sin ruta ni consumidores fue retirado, y las identificaciones del export se toman de la empresa y el profesional configurados. La prueba focalizada se ejecutó en Docker: 9 pruebas, 78 aserciones.

## Resumen ejecutivo

Desde la revisión anterior se incorporaron mejoras verificables en gestión de muestras, permisos, detalle de órdenes, reportes firmados, auditoría parcial, catálogo de remisiones y respaldos de base de datos. También se recuperó la suite PHP en Docker: **336 pruebas pasaron, con 1.802 aserciones**; en JavaScript pasaron **38 pruebas**.

La deuda no está cerrada. Los riesgos que conviene atender primero son la generación RIPS (código de sexo no normalizado y ausencia de una prueba del JSON final), la protección del entorno de tests contra una conexión MySQL de desarrollo, y la falta de registro persistente del consentimiento informado/autorización de datos. El correo tampoco tiene entrega real confirmada: el ejemplo configura el mailer `log` y no hay notificaciones propias de resultados a pacientes o prestadores.

## Progreso verificado desde el 16 de noviembre

| Frente | Progreso | Evidencia |
|---|---|---|
| Gestión de muestras y permisos | El detalle del procedimiento presenta estado, fecha, sede, acompañante e indicaciones, sin formulario de captura de resultados. El cambio de estado y la eliminación tienen controles por permiso/rol. El detalle de la orden ofrece acciones según examen, estado y rol. | [procedimientos/show.blade.php](../resources/views/procedimientos/show.blade.php), [ordenes/show.blade.php](../resources/views/ordenes/show.blade.php), [ProcedimientoController.php](../app/Http/Controllers/ProcedimientoController.php), [PermissionProfilesTest.php](../tests/Feature/Authorization/PermissionProfilesTest.php), [OrdenDetalleTest.php](../tests/Feature/OrdenDetalleTest.php). |
| Turnos de toma de muestras | Hay cola por sede, priorización, atención del siguiente turno, bloqueo transaccional para concurrencia y registro de eventos. | [TurnoMuestraController.php](../app/Http/Controllers/TurnoMuestraController.php), [TurnosMuestraTest.php](../tests/Feature/TurnosMuestraTest.php). |
| Reportes | Se agregó firma compuesta con marca de agua y código HMAC reproducible del contenido clínico. Tiene pruebas dedicadas. Es un mecanismo disuasorio/verificable por código, no una firma digital certificada. | [FirmaReporte.php](../app/Services/FirmaReporte.php), [CodigoVerificacionReporte.php](../app/Services/CodigoVerificacionReporte.php), [FirmaReporteTest.php](../tests/Unit/FirmaReporteTest.php), [CodigoVerificacionReporteTest.php](../tests/Unit/CodigoVerificacionReporteTest.php). |
| Remisiones | El catálogo ahora relaciona CUP, tarifas e IPS externas; se puede consultar, agregar y actualizar desde el flujo de órdenes. El estado continúa mostrándose en la orden. | [RemisionesController.php](../app/Http/Controllers/Api/RemisionesController.php), [CatalogoRemisionesTest.php](../tests/Feature/CatalogoRemisionesTest.php), [OrdenRemision.php](../app/Models/OrdenRemision.php). |
| Auditoría de actividad | Se incorporó un registro propio y un monitor administrativo con filtros por usuario, evento y fecha. Incluye accesos a fichas/historias, operaciones RIPS, sesiones, creación/edición de datos y reportes. Los detalles evitan guardar valores clínicos. | [EventoActividad.php](../app/Models/EventoActividad.php), [RegistrarActividad.php](../app/Services/RegistrarActividad.php), [ActividadController.php](../app/Http/Controllers/ActividadController.php), [MONITOR_EVENTOS.md](./MONITOR_EVENTOS.md), [MonitorActividadTest.php](../tests/Feature/MonitorActividadTest.php). |
| Respaldos | Se agregó ejecución diaria programada, retención configurable, almacenamiento privado y pruebas para fallos, permisos, bloqueo y scheduler. La documentación aclara que no hay copia externa automática ni cifrado adicional. | [RespaldarBaseDeDatos.php](../app/Services/RespaldarBaseDeDatos.php), [DatabaseBackupTest.php](../tests/Feature/DatabaseBackupTest.php), [BACKUPS_BD.md](./BACKUPS_BD.md). |
| Listados y navegación | Se rediseñaron los listados y se incorporaron accesos/navegación por rol; las vistas de turnos están integradas en el listado de procedimientos, no en una plantilla de turnos independiente. | [procedimientos/index.blade.php](../resources/views/procedimientos/index.blade.php), [VistasIndexTest.php](../tests/Feature/VistasIndexTest.php), [NavegacionPorRolTest.php](../tests/Feature/NavegacionPorRolTest.php). |

## Estado de los frentes del checklist

- **ED:** ED-03 a ED-05 siguen cerrados. ED-01/02 continúan pendientes: edición completa de persona, Requests compartidos y renombrado de la vista no están resueltos.
- **OB:** no se encontró un asistente de onboarding ni el endpoint que informe si una instancia está lista. Los cambios de datos/seeders y catálogos no equivalen a onboarding.
- **EX:** EX-02 está cerrado; EX-05, EX-07 y EX-08 avanzaron parcialmente. No hay modelo de perfiles; el CUP manual de una remisión no se valida contra `codigo_cups`, falta la relación opcional con examen y falta cargar el resultado externo.
- **IM:** IM-01, IM-02, IM-04 e IM-05 están cerrados. IM-03 sigue parcial: la orden tiene PDF, pero no se completó el acceso a PDF para un resultado individual e historia.
- **NT:** NT-01 cerrado. SMTP, SPF/DKIM/DMARC y worker no se verificaron en un entorno real. No se hallaron notificaciones propias de resultados para paciente/prestador. [User.php](../app/Models/User.php) no implementa `MustVerifyEmail`; [ProfileController.php](../app/Http/Controllers/ProfileController.php) limpia `email_verified_at` al cambiar el correo, pero no invoca explícitamente el envío de verificación.
- **AU:** AU-02/AU-04 avanzaron, no están completos. El monitor no filtra por recurso/entidad y la auditoría no cubre todos los cambios. AU-01 (política/retención), AU-03 (canal común), AU-05 (consentimiento persistido) y AU-06 a AU-08 siguen abiertos.
- **DT:** DT-14, DT-16 a DT-20 conservan riesgos confirmados en este corte; DT-21 cambió de comportamiento pero requiere decisión funcional. El resto de los ítems abiertos se conserva en el checklist y no se marca como terminado sin prueba de cierre.

## Riesgos vigentes y prioridad recomendada

### Alta

1. **RIPS — DT-16.** La ruta activa `POST /reportes/rips` genera `codSexo` desde el campo de sexo de la persona en vez de `sexo_rips`. `Sexo::normalizar()` y la propiedad `sexo_rips` tienen pruebas unitarias/de presentación, pero falta una prueba de integración que inspeccione el JSON exportado. No se deben incluir valores identificativos de seeders o datos reales en este informe.
2. **Seguridad de ejecución de tests — DT-17.** [tests/TestCase.php](../tests/TestCase.php) no contiene un guard de base de datos. Como la suite usa `RefreshDatabase`, una configuración cacheada que apunte al MySQL de desarrollo mantiene el riesgo operativo documentado en el checklist. La ejecución de esta auditoría aisló config/rutas/eventos y forzó SQLite en memoria.
3. **Consentimiento y autorización de datos — AU-05.** El detalle del procedimiento informa explícitamente que el sistema aún no registra consentimiento informado ni autorización de uso de datos. La información visible no constituye evidencia de consentimiento.
4. **Entrega de correo — NT-02 a NT-05.** [`.env.example`](../.env.example) define `MAIL_MAILER=log`; no se comprobó entrega SMTP. No hay notificación propia de resultado listo ni enlace firmado de descarga para el paciente.

### Media

5. **Enlace de almacenamiento — DT-18.** `public/storage` continúa versionado como symlink absoluto a una ruta del contenedor; no es portable a cPanel/otros contenedores.
6. **Caché de catálogos — DT-14.** [AdministracionController.php](../app/Http/Controllers/AdministracionController.php) conserva la diferencia entre las claves `Eps`/`EPS` y puede despachar `TestJob` desde la petición de la caja.
7. **Registro médico del reporte — DT-20.** [ConstruirReporteResultados.php](../app/Services/ConstruirReporteResultados.php) sigue tomando `numero_documento` del primer empleado prestador. Falta definir el dato profesional real y su ámbito.
8. **Logos SVG — DT-19.** El helper del reporte acepta PNG/JPEG. Los SVG no se convierten ni se incluyen como data URI compatible.
9. **Auditoría — AU-01 a AU-04.** Existe una base útil, pero faltan política de eventos/retención, canal común, filtro por entidad y cobertura de eliminaciones, roles y cambios de estado.
10. **Dashboard — DT-05.** Las órdenes se paginan, pero el dashboard todavía recupera todos los procedimientos y accede a relaciones sin eager loading completo. El N+1 no se puede considerar resuelto.
11. **Remisiones.** Catálogo y tarifas están implementados; el resultado externo no se guarda ni adjunta. El API permite registrar un CUP manual no presente en el catálogo oficial.
12. **Backups.** La automatización local está implementada, pero una copia fuera del hosting/equipo y una restauración periódica en una base aislada siguen dependiendo de la operación.

## Verificación

- **PHP:** ejecutado en el contenedor `app`, con SQLite en memoria y rutas de caché aisladas: 336 pasaron (1.802 aserciones), 0 fallaron, 58,10 s.
- **JavaScript:** `node --test "tests/js/**/*.test.js"`: 38 pasaron, 0 fallaron.
- `pnpm test` no pudo iniciar porque pnpm intentó reconciliar `node_modules` y el proceso no tenía TTY. Se ejecutó directamente el comando Node que define el script `test` de [package.json](../package.json); no se cambiaron manifests ni lockfiles.
- Las referencias locales del informe y el checklist resuelven. La revisión también encontró seis enlaces preexistentes rotos a ejemplos en [INDEX.md](./INDEX.md); se dejan pendientes porque no pertenecen a los hallazgos funcionales de este corte.
- No se verificaron SMTP/DNS, cron del hosting, almacenamiento externo de backups, restauración real ni despliegue cPanel.

## Próximos pasos recomendados

1. **Resuelto 2026-11-30:** corregir DT-16, cubrir el JSON RIPS completo y retirar los datos identificativos/defaults de DT-03; evidencia en [RipsExportTest.php](../tests/Feature/RipsExportTest.php).
2. Implementar el guard de DT-17 antes de volver a ejecutar tests con configuraciones cacheadas.
3. Definir y persistir consentimiento/versión del aviso (AU-01/AU-05) antes de presentar la pantalla como gestión de consentimiento.
4. Acordar alcance y operación de notificaciones, configurar un mailer real y probar verificación/cambio de email y resultado listo con `Mail::fake()` y entrega de staging.
5. Resolver la decisión D-09 del dato profesional del reporte y D-10 del cierre con exámenes anulados.
6. Hacer portable `public/storage`; validar una copia externa y un ejercicio de restauración.
7. Continuar con onboarding y modelo de perfiles después de acordar D-01/D-02.
