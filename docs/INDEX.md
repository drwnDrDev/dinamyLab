# Índice de documentación

**Actualizado:** 2026-12-29. Documentos que coinciden con el código revisado en esta rama.

## Documentos vigentes

| Archivo | Para qué sirve |
|---|---|
| [MONITOR_EVENTOS.md](./MONITOR_EVENTOS.md) | Consulta administrativa de actividad: eventos, alcance de impresión/descarga, instalación y operación. |
| [MANUAL.md](./MANUAL.md) | **Empezar aquí.** Funcionamiento de la aplicación, flujos, roles y permisos, hallazgos de autorización y estado por módulo. |
| [ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md](./ARQUITECTURA_Y_VIABILIDAD_COMERCIAL.md) | Estado técnico, deuda, costos, pricing (incluye el borrador del Plan Emprendedor), tiempos y riesgos para propuestas comerciales. |
| [CHECKLIST_DEUDA_TECNICA.md](./CHECKLIST_DEUDA_TECNICA.md) | Issues de deuda técnica por prioridad y viabilidad, con estado y comentarios (pendiente, a deprecar, omitido). |
| [INFORME_AUDITORIA_DEUDA_TECNICA_2026-12-29.md](./INFORME_AUDITORIA_DEUDA_TECNICA_2026-12-29.md) | Estado actualizado de deuda, cambios desde el 30 de noviembre y riesgos prioritarios verificados en código. |
| [INFORME_AUDITORIA_DEUDA_TECNICA_2026-11-29.md](./INFORME_AUDITORIA_DEUDA_TECNICA_2026-11-29.md) | Progreso verificado de la deuda técnica desde la revisión del 2026-11-16, riesgos vigentes y prioridades. |
| [ROADMAP_SEMANAL_2026-11-30_A_2026-12-06.md](./ROADMAP_SEMANAL_2026-11-30_A_2026-12-06.md) | Plan de trabajo semanal con prioridades, criterios de aceptación y dependencias de aprobación. |
| [INFORME_VALORES_REFERENCIA.md](./INFORME_VALORES_REFERENCIA.md) | Cómo se almacenan, seleccionan y reportan los valores de referencia; qué pasa al cambiar `tipo_dato` y estrategias para flexibilizarlo. |
| [ENTORNO_DOCKER_WSL.md](./ENTORNO_DOCKER_WSL.md) | Montar el entorno local con WSL 2 + Docker Compose. |
| [DESPLIEGUE_INSTANCIAS.md](./DESPLIEGUE_INSTANCIAS.md) | Runbook de cPanel: una instancia por cliente, migraciones, operación. |
| [BACKUPS_BD.md](./BACKUPS_BD.md) | Backups diarios de MySQL, retención, activación en Docker/cPanel y restauración. |
| [RESTAURACION_BD.md](./RESTAURACION_BD.md) | Prueba de borrado y restauración en un contenedor temporal, verificación de datos y solución de archivos de 0 bytes. |
| [IMPORTACION_LEGADO.md](./IMPORTACION_LEGADO.md) | Plan pendiente de incorporación incremental que prioriza producción, conciliación de personas y recuperación del histórico; incluye el antecedente de reemplazo. |
| [CLAUDE.md](./CLAUDE.md) | Instrucciones internas para Claude Code; no es documentación de usuario. |

## Diseño y planes

| Archivo | Para qué sirve |
|---|---|
| [superpowers/specs/2026-10-30-multitenant-design.md](./superpowers/specs/2026-10-30-multitenant-design.md) | Diseño del aislamiento y del despliegue por instancia. |
| [superpowers/plans/2026-10-30-despliegue-multicliente.md](./superpowers/plans/2026-10-30-despliegue-multicliente.md) | Plan de trabajo del despliegue multicliente. Que una tarea esté listada no significa que esté terminada. |

## Ejemplos fuera de `docs/`

Material ilustrativo o prototipos. No son rutas de ejecución, contratos API ni código aprobado para producción.

| Archivo | Advertencia |
|---|---|
| [EjemploSistemaCitas.jsx](../resources/js/components/EjemploSistemaCitas.jsx) | Interfaz de ejemplo de pre-registro; las notificaciones y la analítica son ilustrativas. |
| [CrearOrdenComponentMejorado.jsx](../resources/js/components/ejemplos/CrearOrdenComponentMejorado.jsx) | Propuesta de interfaz; no reemplaza el flujo montado en Blade. |
| [ejemplo-inicializar-paises.js](../resources/js/ejemplos/ejemplo-inicializar-paises.js) | Sus claves de `localStorage` no coinciden del todo con el formulario de Convenios. |
| [ejemplo15.json](../resources/utils/ejemplo15.json) | Estructura de muestra de un examen; no son datos clínicos reales. |
| [ejemploCrearFromulario.js](../resources/utils/ejemploCrearFromulario.js), [ejemploStore.php](../resources/utils/ejemploStore.php) | Código legado o de muestra. |
| [factura_ubl_ejemplo.php](../resources/utils/factura_ubl_ejemplo.php), [factura_ejemplo.xml](../storage/app/factura_ejemplo.xml) | Muestras UBL; no prueban que la facturación funcione. |

## Mantener este índice

- Un documento nuevo en `docs/` se agrega aquí con una línea que explique para qué sirve.
- Si un documento deja de coincidir con el código, se corrige o se borra; no se conserva como "histórico".
- Las cifras (horas, costos, versiones) viven solo en el documento de viabilidad, para no duplicarlas.
