<?php

use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\ActualizacionWebController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ConvenioController;
use App\Http\Controllers\CodigoCupController;
use App\Http\Controllers\CodigoDiagnosticoController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\EstadoDespliegueController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\OrdenController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProcedimientoController;
use App\Http\Controllers\ReprocesarController;
use App\Http\Controllers\ResultadosController;
use App\Http\Controllers\ResolucionController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ExamenController;
use App\Http\Controllers\SedeController;
use App\Http\Controllers\SolicitudAnulacionController;
use App\Http\Controllers\TurnoMuestraController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->to(route('dashboard', absolute: false))
    : view('welcome'));


Route::middleware(['auth', 'verified', 'role:admin'])->group(function () {
    Route::get('/reprocesar', [ReprocesarController::class, 'showUploadForm'])->name('reprocesar.upload');
    Route::post('/reprocesar', [ReprocesarController::class, 'upload'])->name('reprocesar.upload.post');
    Route::post('/reprocesar/reprocesar', [ReprocesarController::class, 'reprocesar'])->name('reprocesar.reprocesar');
    Route::get('/reprocesar/exportar', [ReprocesarController::class, 'exportar'])->name('reprocesar.exportar');
});

Route::middleware('auth')->group(function () {
    Route::get('/peploy-test', EstadoDespliegueController::class)
        ->middleware(['verified', 'role:admin'])->name('deploy-test');
    Route::get('/anulaciones', [SolicitudAnulacionController::class, 'index'])
        ->middleware('role:admin')->name('anulaciones.index');
    Route::patch('/anulaciones/{solicitud}', [SolicitudAnulacionController::class, 'resolver'])
        ->middleware('role:admin')->name('anulaciones.resolver');
    Route::get('/admin/actividad', [\App\Http\Controllers\ActividadController::class, 'index'])
        ->middleware('role:admin')->name('actividad.index');
    Route::post('/resultados/actividad/impresion', [\App\Http\Controllers\ActividadController::class, 'impresion'])
        ->middleware(['can:ver_resultado', 'throttle:60,1'])->name('actividad.impresion');
    Route::get('/dashboard', [EmpleadoController::class, 'select'])
        ->middleware('can:ver_persona')
        ->name('dashboard');
    Route::get('/inicio/resumen', [EmpleadoController::class, 'resumenDashboard'])
        ->middleware('can:ver_persona')
        ->name('inicio.resumen');
    Route::get('/inicio', [EmpleadoController::class, 'dashboard'])
        ->middleware('can:ver_persona')
        ->name('inicio');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('administracion/sede/{sede}', [SedeController::class, 'elegirSede'])->name('elegir.sede');

    Route::get('/personas/create', [PersonaController::class, 'create'])
        ->middleware('can:crear_persona')
        ->name('personas.create');

    Route::middleware('can:ver_persona')->group(function () {
        Route::get('/personas', [PersonaController::class, 'index'])->name('personas');
        Route::get('/personas/{persona}', [PersonaController::class, 'show'])->name('personas.show');
    });

    Route::middleware('can:crear_persona')->group(function () {
        Route::post('/personas/store', [PersonaController::class, 'store'])->name('personas.store');
    });

    Route::middleware('role_or_permission:admin|editar_persona')->group(function () {
        Route::get('/personas/{persona}/edit', [PersonaController::class, 'edit'])->name('personas.edit');
        Route::put('/personas/{persona}', [PersonaController::class, 'update'])->name('personas.update');
        Route::patch('/personas/{persona}/informacion/{campo}', [PersonaController::class, 'updateField'])
            ->whereIn('campo', [
                'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido',
                'fecha_nacimiento', 'sexo', 'tipo_documento_id', 'numero_documento',
                'telefono', 'municipio_id', 'direccion', 'eps', 'tipo_afiliacion',
            ])
            ->name('personas.campo.update');
        Route::patch('/personas/{persona}/telefonos/{telefono}', [PersonaController::class, 'updateTelefono'])
            ->whereNumber('telefono')
            ->name('personas.telefonos.update');
    });

    Route::delete('/personas/{persona}', [PersonaController::class, 'destroy'])
        ->middleware('can:eliminar_persona')
        ->name('personas.destroy');

    Route::middleware('can:ver_orden')->group(function () {
        Route::get('/ordenes-medicas', [OrdenController::class, 'index'])->name('ordenes');
        Route::get('/ordenes-medicas/{orden}/ver', [OrdenController::class, 'show'])->name('ordenes.show');
    });

    Route::middleware('can:crear_orden')->group(function () {
        Route::get('/ordenes-medicas/create/{persona?}', [OrdenController::class, 'create'])->name('ordenes.create');
        Route::post('/ordenes-medicas/store', [OrdenController::class, 'store'])->name('ordenes.store');
    });

    Route::middleware('can:editar_orden')->group(function () {
        Route::get('/ordenes-medicas/{orden}/edit', [OrdenController::class, 'edit'])->name('ordenes.edit');
        Route::patch('/ordenes-medicas/{orden}/remisiones/{remision}/estado', [OrdenController::class, 'actualizarEstadoRemision'])          
            ->name('ordenes.remisiones.estado');
        Route::put('/ordenes-medicas/{orden}', [OrdenController::class, 'update'])->name('ordenes.update');
    });

    Route::delete('/ordenes-medicas/{orden}', [OrdenController::class, 'destroy'])
        ->middleware('can:eliminar_orden')
        ->name('ordenes.destroy');

    Route::middleware('can:ver_procedimiento')->group(function () {
        Route::get('/procedimientos', [ProcedimientoController::class, 'index'])->name('procedimientos');
        Route::get('/procedimientos/{procedimiento}', [ProcedimientoController::class, 'show'])->name('procedimientos.show');
    });

    Route::patch('/procedimientos/{procedimiento}/estado', [ProcedimientoController::class, 'observaciones'])
        ->middleware('can:ver_procedimiento')
        ->name('procedimientos.observaciones');

    Route::middleware(['can:ver_procedimiento', 'can:gestionar_procedimiento'])->group(function () {
        Route::patch('/procedimientos/{procedimiento}/avanzar-estado', [ProcedimientoController::class, 'avanzarEstado'])
            ->middleware('role:admin')
            ->name('procedimientos.avanzar-estado');
        Route::patch('/procedimientos/{procedimiento}/prioridad-muestra', [TurnoMuestraController::class, 'prioridad'])
            ->name('procedimientos.prioridad-muestra');
        Route::patch('/procedimientos/{procedimiento}/atender-muestra', [TurnoMuestraController::class, 'atender'])
            ->name('procedimientos.atender-muestra');
    });

    Route::delete('/procedimientos/{procedimiento}', [ProcedimientoController::class, 'destroy'])
        ->middleware('role:admin')
        ->name('procedimientos.destroy');

    Route::middleware('can:ver_resultado')->group(function () {
        Route::get('/resultados', [ResultadosController::class, 'index'])->name('resultados');
        Route::get('/ordenes-medicas/{orden}/reporte-resultados', [ResultadosController::class, 'reporteOrden'])
            ->name('resultados.reporte_orden');
        Route::get('/resultados/orden/{orden}/pdf', [ResultadosController::class, 'reporteOrdenPdf'])
            ->name('resultados.reporte_pdf');
        Route::get('/resultados/{procedimiento}/ver', [ResultadosController::class, 'show'])->name('resultados.show');
        Route::get('/resultados/{persona}/historia', [ResultadosController::class, 'historia'])->name('resultados.historia');
        Route::post('/resultados/{persona}/historia', [ResultadosController::class, 'historia_show'])->name('resultados.historia_show');
    });

    Route::middleware([\App\Http\Middleware\EnsurePrestador::class, 'can:registrar_resultado'])->group(function () {
        Route::get('/resultados/{procedimiento}', [ResultadosController::class, 'create'])->name('resultados.create');
        Route::post('/resultados/{procedimiento}/store', [ResultadosController::class, 'store'])->name('resultados.store');
        Route::get('/examenes/{examen}/lote', [ExamenController::class, 'lote'])->name('examenes.lote');
        Route::post('/examenes/{examen}/lote/resultados', [ExamenController::class, 'guardarLote'])->name('examenes.lote.store');
    });

    Route::middleware([\App\Http\Middleware\EnsurePrestador::class, 'can:editar_resultado'])->group(function () {
        Route::get('/resultados/{procedimiento}/edit', [ResultadosController::class, 'edit'])->name('resultados.edit');
        Route::put('/resultados/{procedimiento}/update', [ResultadosController::class, 'update'])->name('resultados.update');
    });

    Route::middleware('can:ver_examen')->group(function () {
        Route::get('/examenes', [ExamenController::class, 'index'])->name('examenes');
        Route::get('/examenes/cotizacion', [ExamenController::class, 'cotizacion'])->name('examenes.cotizacion');
        Route::get('/examenes/{examen}', [ExamenController::class, 'show'])->name('examenes.show');
    });

    Route::middleware('role_or_permission:admin|ver_reportes')->group(function () {
        Route::get('reportes', [ProcedimientoController::class, 'reportes'])->name('reportes');
        Route::get('reportes/examenes', [ProcedimientoController::class, 'reporteExamenes'])->name('reportes.examenes');
        Route::get('reportes/examenes/datos', [ProcedimientoController::class, 'datosReporteExamenes'])->name('reportes.examenes.datos');
        Route::get('reportes/examenes/{examen}', [ProcedimientoController::class, 'reporteExamenIndividual'])->whereNumber('examen')->name('reportes.examenes.show');
        Route::get('reportes/examenes/{examen}/datos', [ProcedimientoController::class, 'datosReporteExamenIndividual'])->whereNumber('examen')->name('reportes.examenes.show.datos');
    });

    Route::match(['get', 'post'], 'search', [SearchController::class, 'search'])
        ->middleware('can:ver_persona')
        ->name('search');

    Route::get('/admin/sedes/{sede}', [SedeController::class, 'show'])
        ->whereNumber('sede')
        ->middleware('can:ver_examen')->name('sedes.show');

    Route::middleware(['verified', 'role:admin'])->group(function () {
        Route::prefix('admin/actualizaciones')->name('actualizaciones.')->group(function () {
            Route::get('/', [ActualizacionWebController::class, 'index'])->name('index');
            Route::get('/estado', [ActualizacionWebController::class, 'estado'])->name('estado');
            Route::post('/iniciar', [ActualizacionWebController::class, 'iniciar'])->name('iniciar');
            Route::post('/avanzar', [ActualizacionWebController::class, 'avanzar'])->name('avanzar');
        });
        Route::prefix('admin/backups')->name('backups.')->group(function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::post('/', [BackupController::class, 'store'])->middleware('throttle:3,1')->name('store');
            Route::get('/{backup}/descargar', [BackupController::class, 'download'])->name('download');
            Route::delete('/{backup}', [BackupController::class, 'destroy'])->name('destroy');
        });
        Route::get('/caja', [AdministracionController::class, 'caja'])->name('caja');
        Route::get('parametros', [App\Http\Controllers\ParametroController::class, 'index'])->name('parametros.index');
        Route::get('admin/empresa', [App\Http\Controllers\EmpresaController::class, 'show'])->name('empresa.show');
        Route::get('/admin/dashboard', [EmpleadoController::class, 'dashboard'])->name('admin.dashboard');
        Route::resource('/admin/empleados', EmpleadoController::class)->except(['index']);
        Route::resource('/admin/sedes', SedeController::class)->except(['index', 'show']);
        Route::get('/cups', [CodigoCupController::class, 'index'])->name('cups.index');
        Route::post('/cups/buscar', [CodigoCupController::class, 'search'])->name('cups.search');
        Route::get('/cups/{codigoCup}', [CodigoCupController::class, 'show'])->name('cups.show');
        Route::get('/cie10', [CodigoDiagnosticoController::class, 'index'])->name('cie10.index');
        Route::post('/cie10/buscar', [CodigoDiagnosticoController::class, 'search'])->name('cie10.search');
        Route::get('/cie10/{codigoDiagnostico}', [CodigoDiagnosticoController::class, 'show'])->name('cie10.show');
        Route::get('/administracion/configuracion', [AdministracionController::class, 'setup'])->name('empleados.index');
        Route::resource('convenios', ConvenioController::class)->except(['index', 'show']);
        Route::get('/convenios', [ConvenioController::class, 'index'])->name('convenios.index');
        Route::get('/convenios/{convenio}', [ConvenioController::class, 'show'])
            ->whereNumber('convenio')
            ->name('convenios.show');
        Route::get('/facturas/create/{persona}', [FacturaController::class, 'create'])->name('facturas.create');
        Route::post('/facturas/store', [FacturaController::class, 'store'])->name('facturas.store');
        Route::get('/facturas/resoluciones/create', [ResolucionController::class, 'create'])->name('resoluciones.create');
        Route::post('/facturas/resoluciones/store', [ResolucionController::class, 'store'])->name('resoluciones.store');
        Route::get('/facturas/resoluciones', [ResolucionController::class, 'index'])->name('resoluciones.index');
        Route::get('/facturas/resoluciones/{resolucion}', [ResolucionController::class, 'show'])->name('resoluciones.show');
        Route::get('/facturas/resoluciones/{resolucion}/edit', [ResolucionController::class, 'edit'])->name('resoluciones.edit');
        Route::put('/facturas/resoluciones/{resolucion}', [ResolucionController::class, 'update'])->name('resoluciones.update');
        Route::delete('/facturas/resoluciones/{resolucion}', [ResolucionController::class, 'destroy'])->name('resoluciones.destroy');
    });

    Route::post('reportes/rips', [ProcedimientoController::class, 'json_rips'])
        ->middleware(['verified', 'can:ver_reportes'])
        ->name('descargar.rips');

    Route::post('reportes/rips/cuv', [\App\Http\Controllers\RipsCuvController::class, 'store'])
        ->middleware(['verified', 'can:ver_reportes'])
        ->name('rips.cuv.store');

    Route::middleware(['verified', 'can:ver_reportes'])->prefix('reportes/cuv')->name('reportes.cuv.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RipsCuvController::class, 'index'])->name('index');
        Route::get('/{envio}', [\App\Http\Controllers\RipsCuvController::class, 'show'])->whereNumber('envio')->name('show');
    });

    Route::middleware('can:ver_facturas')->group(function () {
        Route::get('/facturas', [FacturaController::class, 'index'])->name('facturas');
        Route::get('/facturas/{factura}', [FacturaController::class, 'show'])->name('facturas.show');
    });
});

require __DIR__.'/auth.php';
