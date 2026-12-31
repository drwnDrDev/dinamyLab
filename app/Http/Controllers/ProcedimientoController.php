<?php

namespace App\Http\Controllers;

use App\Estado;
use App\Models\Examen;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Sede;
use App\Services\ControlSede;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class ProcedimientoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'busqueda' => 'nullable|string|max:100',
            'estado' => ['nullable', \Illuminate\Validation\Rule::in([Estado::PENDIENTE->value, Estado::PROCESO->value])],
        ]);
        $pendientesMuestra = ($filters['estado'] ?? Estado::PROCESO->value) === Estado::PENDIENTE->value;
        $sede = $request->user()->hasRole('admin')
            ? $request->session()->get('sede')
            : ControlSede::autorizarSedeActiva($request);
        if ($pendientesMuestra && ! $sede) {
            return redirect()->route('dashboard')->with('warning', 'Seleccione una sede para consultar los turnos de muestras.');
        }
        $busqueda = trim($filters['busqueda'] ?? '');
        $query = Procedimiento::query();
        if ($pendientesMuestra) {
            $sede = ControlSede::autorizarSedeActiva($request);
            // Numerar antes de buscar o paginar mantiene el turno real de cada procedimiento.
            $cola = Procedimiento::where('sede_id', $sede->id)->pendientesDeMuestra()
                ->select('procedimientos.*')
                ->selectRaw('ROW_NUMBER() OVER (ORDER BY prioridad_muestra DESC, created_at ASC, id ASC) AS turno_muestra');
            $query->fromSub($cola, 'procedimientos')->orderBy('turno_muestra');
        } else {
            $query->when(! $request->user()->hasRole('admin'), fn ($query) => $query->where('sede_id', $sede->id))
                ->where('estado', Estado::PROCESO->value)->orderByDesc('updated_at');
        }
        $procedimientos = $query->with(['orden.paciente', 'examen'])
            ->when($busqueda !== '', function ($query) use ($busqueda) {
                $query->where(function ($query) use ($busqueda) {
                    $query->whereHas('orden', fn ($orden) => $orden->where('numero', 'like', "%{$busqueda}%")
                        ->orWhereHas('paciente', function ($paciente) use ($busqueda) {
                            $paciente->where('numero_documento', 'like', "%{$busqueda}%")
                                ->orWhere('primer_nombre', 'like', "%{$busqueda}%")
                                ->orWhere('segundo_nombre', 'like', "%{$busqueda}%")
                                ->orWhere('primer_apellido', 'like', "%{$busqueda}%")
                                ->orWhere('segundo_apellido', 'like', "%{$busqueda}%");
                        }))
                        ->orWhereHas('examen', fn ($examen) => $examen->where('nombre', 'like', "%{$busqueda}%"));
                });
            })
            ->paginate(25)
            ->withQueryString();

        return view('procedimientos.index', compact('procedimientos', 'pendientesMuestra', 'sede'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $ordenes =Orden::with(['paciente'])
            ->where('estado', '!=', 'CANCELADA')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('procedimientos.resultados', compact('ordenes'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Procedimiento $procedimiento)
    {
        ControlSede::autorizarProcedimiento(request(), $procedimiento);

        if (request()->user()->hasRole('agente')) {
            if ($procedimiento->tieneResultadosPublicados()) {
                return redirect()->route('resultados.show', $procedimiento);
            }
            if (! in_array($procedimiento->estado, [Estado::TERMINADO->value, Estado::ENTREGADO->value], true)) {
                return redirect()->route('dashboard')
                    ->with('warning', 'No tienes permisos para crear o completar resultados de este procedimiento.');
            }
        }

        $procedimiento->load([
            'orden.paciente.tipo_documento',
            'orden.paciente.contactoEmergencia.acompanante.tipo_documento',
            'contactoEmergencia.acompanante.tipo_documento',
            'examen',
            'sede',
            'observaciones',
        ]);
        $navegacion = $procedimiento->procedimientosAdyacentesEnOrden();

        return view('procedimientos.show', compact('procedimiento', 'navegacion'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Procedimiento $procedimiento)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Procedimiento $procedimiento)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Procedimiento $procedimiento)
    {
        abort_unless(request()->user()->hasRole('admin'), 403);
        ControlSede::autorizarProcedimiento(request(), $procedimiento);
        abort_if($procedimiento->bloqueadoPorRips(), 409, 'No se puede eliminar un procedimiento exportado a RIPS.');
        abort(409, 'Los exámenes solo se pueden quitar desde la edición de la orden, si el procedimiento no ha terminado.');
    }

    public function resultado()
    {
        $ordenes = Orden::with(['paciente'])
            ->where('estado', '!=', 'CANCELADA')
            ->orderBy('created_at', 'desc')
            ->get();
        return view('procedimientos.resultados', compact('ordenes'));
    }
    /**
     * Display a listing of the examenes.
     */

    public function reportes(Request $request){

        $sede = $request->user()->hasRole('admin')
            ? null
            : ControlSede::autorizarSedeActiva($request);
        $sedes = $sede ? collect([$sede]) : Sede::all();

        $validated = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        ]);
        $startDate = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();
        $procedimientos = Procedimiento::with(['examen'])
            ->pendientesDeRips()
            ->where('fecha', '>=', $startDate)
            ->where('fecha', '<=', $endDate)
            ->when($sede, fn ($query) => $query->where('sede_id', $sede->id))
            ->selectRaw('examen_id, COUNT(*) as total_procedimientos')
            ->groupBy('examen_id')
            ->orderByDesc('total_procedimientos')
            ->get();
        \App\Services\RegistrarActividad::registrar('rips.reporte_consultado', $sede, [
            'fecha_inicio' => $startDate->toDateString(),
            'fecha_fin' => $endDate->toDateString(),
            'cantidad_procedimientos' => (int) $procedimientos->sum('total_procedimientos'),
            'alcance' => $sede ? 'sede' : 'instancia',
        ], usarContextoSesion: $sede !== null);

        return view('procedimientos.rips', compact('procedimientos', 'sedes','startDate', 'endDate'));
    }

    public function reporteExamenes(Request $request)
    {
        $sede = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $sedes = $sede ? collect([$sede]) : Sede::orderBy('nombre')->get();
        $sexos = \App\Models\Sexo::orderBy('nombre')->get(['codigo', 'nombre']);
        $validated = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
        ]);
        $startDate = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();

        return view('procedimientos.reporte-examenes', compact('sedes', 'sexos', 'startDate', 'endDate', 'sede', 'validated'));
    }

    public function reporteExamenIndividual(Request $request, Examen $examen)
    {
        $sede = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $sedes = $sede ? collect([$sede]) : Sede::orderBy('nombre')->get();
        $sexos = \App\Models\Sexo::orderBy('nombre')->get(['codigo', 'nombre']);
        $validated = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'sexo' => ['nullable', 'string', 'exists:sexos,codigo'],
            'edad' => ['nullable', 'integer', 'between:0,120'],
            'edad_desde' => ['nullable', 'required_with:edad_hasta', 'integer', 'between:0,120'],
            'edad_hasta' => ['nullable', 'required_with:edad_desde', 'integer', 'between:0,120', 'gte:edad_desde'],
        ]);
        $startDate = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();

        return view('procedimientos.reporte-examen-individual', compact('examen', 'sedes', 'sexos', 'startDate', 'endDate', 'sede', 'validated'));
    }

    public function datosReporteExamenes(Request $request)
    {
        $sedeActiva = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $validated = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'sexo' => ['nullable', 'string', 'exists:sexos,codigo'],
            'edad' => ['nullable', 'integer', 'between:0,120'],
            'edad_desde' => ['nullable', 'required_with:edad_hasta', 'integer', 'between:0,120'],
            'edad_hasta' => ['nullable', 'required_with:edad_desde', 'integer', 'between:0,120', 'gte:edad_desde'],
        ]);
        $startDate = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();
        $fechaEdad = now()->startOfDay();

        $procedimientos = Procedimiento::query()
            ->pendientesDeRips()
            ->whereBetween('fecha', [$startDate, $endDate])
            ->when($sedeActiva, fn ($query) => $query->where('sede_id', $sedeActiva->id))
            ->when(! $sedeActiva && ! empty($validated['sede_id']), fn ($query) => $query->where('sede_id', $validated['sede_id']))
            ->whereHas('orden.paciente', function ($paciente) use ($validated, $fechaEdad) {
                if (! empty($validated['sexo'])) $paciente->where('sexo', $validated['sexo']);
                if (isset($validated['edad'])) {
                    $edad = (int) $validated['edad'];
                    $paciente->whereBetween('fecha_nacimiento', [
                        $fechaEdad->copy()->subYears($edad + 1)->addDay()->toDateString(),
                        $fechaEdad->copy()->subYears($edad)->toDateString(),
                    ]);
                }
                if (isset($validated['edad_desde'])) {
                    $paciente->where('fecha_nacimiento', '<=', $fechaEdad->copy()->subYears((int) $validated['edad_desde'])->toDateString());
                }
                if (isset($validated['edad_hasta'])) {
                    $paciente->where('fecha_nacimiento', '>=', $fechaEdad->copy()->subYears((int) $validated['edad_hasta'] + 1)->addDay()->toDateString());
                }
            })
            ->with('examen:id,nombre')
            ->selectRaw('examen_id, COUNT(*) as total_procedimientos')
            ->groupBy('examen_id')
            ->orderByDesc('total_procedimientos')
            ->get();

        return response()->json($procedimientos->map(fn ($item) => [
            'id' => (int) $item->examen_id,
            'examen' => $item->examen?->nombre ?? 'Examen sin nombre',
            'total' => (int) $item->total_procedimientos,
        ])->values());
    }

    public function datosReporteExamenIndividual(Request $request, Examen $examen)
    {
        $sedeActiva = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $validated = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'sede_id' => ['nullable', 'integer', 'exists:sedes,id'],
            'sexo' => ['nullable', 'string', 'exists:sexos,codigo'],
            'edad' => ['nullable', 'integer', 'between:0,120'],
            'edad_desde' => ['nullable', 'required_with:edad_hasta', 'integer', 'between:0,120'],
            'edad_hasta' => ['nullable', 'required_with:edad_desde', 'integer', 'between:0,120', 'gte:edad_desde'],
        ]);
        $startDate = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
        $endDate = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();
        $fechaEdad = now()->startOfDay();

        $procedimientos = Procedimiento::query()
            ->pendientesDeRips()
            ->where('examen_id', $examen->id)
            ->whereBetween('fecha', [$startDate, $endDate])
            ->when($sedeActiva, fn ($query) => $query->where('sede_id', $sedeActiva->id))
            ->when(! $sedeActiva && ! empty($validated['sede_id']), fn ($query) => $query->where('sede_id', $validated['sede_id']))
            ->whereHas('orden.paciente', function ($paciente) use ($validated, $fechaEdad) {
                if (! empty($validated['sexo'])) $paciente->where('sexo', $validated['sexo']);
                if (isset($validated['edad'])) {
                    $edad = (int) $validated['edad'];
                    $paciente->whereBetween('fecha_nacimiento', [
                        $fechaEdad->copy()->subYears($edad + 1)->addDay()->toDateString(),
                        $fechaEdad->copy()->subYears($edad)->toDateString(),
                    ]);
                }
                if (isset($validated['edad_desde'])) {
                    $paciente->where('fecha_nacimiento', '<=', $fechaEdad->copy()->subYears((int) $validated['edad_desde'])->toDateString());
                }
                if (isset($validated['edad_hasta'])) {
                    $paciente->where('fecha_nacimiento', '>=', $fechaEdad->copy()->subYears((int) $validated['edad_hasta'] + 1)->addDay()->toDateString());
                }
            })
            ->with(['orden.paciente', 'sede'])
            ->orderByDesc('fecha')
            ->paginate(50)
            ->through(fn ($procedimiento) => [
                'id' => $procedimiento->id,
                'fecha' => $procedimiento->fecha?->format('Y-m-d H:i'),
                'orden' => $procedimiento->orden?->numero,
                'paciente' => $procedimiento->orden?->paciente?->nombreCompleto() ?? 'Paciente no disponible',
                'sexo' => $procedimiento->orden?->paciente?->sexo_nombre ?? 'No especificado',
                'sede' => $procedimiento->sede?->nombre ?? 'No disponible',
                'estado' => $procedimiento->estado,
            ]);

        return response()->json($procedimientos);
    }

    public function examenes()
    {
        $examenes = Examen::with(['procedimientos', 'ordenes'])
            ->orderBy('nombre')
            ->get();
        return view('procedimientos.examenes', compact('examenes'));
    }
    public function avanzarEstado(Request $request, Procedimiento $procedimiento)
    {
        ControlSede::autorizarProcedimiento($request, $procedimiento);
        $datos = $request->validate([
            'estado_actual' => ['required', \Illuminate\Validation\Rule::enum(Estado::class)],
        ]);

        DB::transaction(function () use ($request, $procedimiento, $datos) {
            $procedimiento = Procedimiento::whereKey($procedimiento->id)->lockForUpdate()->firstOrFail();
            ControlSede::autorizarProcedimiento($request, $procedimiento);
            abort_if($procedimiento->bloqueadoPorRips(), 409, 'No se puede cambiar el estado de un procedimiento exportado a RIPS.');

            if ($procedimiento->estado !== $datos['estado_actual']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'estado_actual' => 'El estado del procedimiento cambió. Actualice la orden antes de continuar.',
                ]);
            }

            $siguiente = Estado::from($procedimiento->estado)->siguiente();
            if ($siguiente === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'estado_actual' => 'El procedimiento ya no tiene un siguiente estado.',
                ]);
            }

            $anterior = $procedimiento->estado;
            \App\Services\ResponsableProcedimiento::asignar($procedimiento, $siguiente->value);
            $procedimiento->registrarFinalizacionManual($siguiente->value);
            $procedimiento->update(['estado' => $siguiente->value]);
            $procedimiento->observaciones()->create([
                'observacion' => 'Cambio desde la orden: '.$anterior.' → '.$siguiente->value.'.',
            ]);
        });

        return redirect()->route('ordenes.show', $procedimiento->orden_id)
            ->with('success', 'Estado del procedimiento actualizado correctamente.');
    }

    public function observaciones(Request $request, Procedimiento $procedimiento)
    {
        ControlSede::autorizarProcedimiento($request, $procedimiento);
        abort_if($procedimiento->bloqueadoPorRips(), 409, 'No se puede cambiar el estado de un procedimiento exportado a RIPS.');
        $estadosSinPermisoGestion = [
            \App\Estado::PENDIENTE->value,
            \App\Estado::MUESTRA->value,
            \App\Estado::ENTREGADO->value,
        ];
        $validated = $request->validate([
            'observacion' => 'required|string|max:255',
            'estado' => ['required', \Illuminate\Validation\Rule::enum(\App\Estado::class)],
        ]);
        abort_unless(
            $request->user()->can('gestionar_procedimiento')
                || in_array($validated['estado'], $estadosSinPermisoGestion, true),
            403,
            'No tienes permiso para cambiar el procedimiento a ese estado.'
        );
        $procedimiento = DB::transaction(function () use ($request, $procedimiento, $validated, $estadosSinPermisoGestion) {
            $procedimiento = Procedimiento::whereKey($procedimiento->id)->lockForUpdate()->firstOrFail();
            ControlSede::autorizarProcedimiento($request, $procedimiento);
            abort_if($procedimiento->bloqueadoPorRips(), 409, 'No se puede cambiar el estado de un procedimiento exportado a RIPS.');
            abort_unless(
                $request->user()->can('gestionar_procedimiento')
                    || in_array($validated['estado'], $estadosSinPermisoGestion, true),
                403,
                'No tienes permiso para cambiar el procedimiento a ese estado.'
            );
            abort_if(! $request->user()->hasRole('admin')
                && ($validated['estado'] === \App\Estado::ANULADO->value || $procedimiento->estado === \App\Estado::ANULADO->value),
                403, 'La anulación de un examen debe ser revisada por administración.');
            \App\Services\ResponsableProcedimiento::asignar($procedimiento, $validated['estado']);
            $procedimiento->registrarFinalizacionManual($validated['estado']);
            $procedimiento->estado = $validated['estado'];
            $procedimiento->save();
            $procedimiento->observaciones()->create([
                'observacion' => $validated['observacion'],
            ]);
            return $procedimiento;
        });


        if (! $request->expectsJson()) {
            return redirect()->route('procedimientos.show', $procedimiento)
                ->with('success', 'Estado del procedimiento actualizado correctamente.');
        }

        return response()->json([
            'message' => 'Observación actualizada correctamente',
            'estado' => $procedimiento->estado,
            'observacion' => $validated['observacion'],
        ]);
    }

public function json_rips(Request $request)
{
    if (is_string($request->input('numero_factura'))) {
        $request->merge(['numero_factura' => strtoupper(trim($request->input('numero_factura')))]);
    }
    $validated = $request->validate([
        'sede_id' => ['required', 'integer', 'exists:sedes,id'],
        'fecha_inicio' => ['nullable', 'date'],
        'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'numero_factura' => ['nullable', 'string', 'max:20', 'regex:/\A[A-Z0-9]+\z/'],
    ], [
        'numero_factura.regex' => 'El número de factura solo puede contener letras y números, sin espacios.',
    ]);
    $sede = Sede::findOrFail($validated['sede_id']);
    ControlSede::autorizarEleccion($request, $sede);

    $fechaInicio = Carbon::parse($validated['fecha_inicio'] ?? now()->startOfMonth())->startOfDay();
    $fechaFin = Carbon::parse($validated['fecha_fin'] ?? now()->endOfMonth())->endOfDay();
    [$procedimientos, $json, $envio] = DB::transaction(function () use ($request, $validated, $sede, $fechaInicio, $fechaFin) {
        $procedimientosParaEnvio = Procedimiento::query()
            ->with([
                'orden.paciente.tipo_documento',
                'sede.empresa',
                'empleado.tipo_documento',
                'examen',
                'servicioHabilitado',
                'diagnosticoPrincipal',
                'diagnosticoRelacionado',
            ])
            ->whereBetween('fecha', [$fechaInicio, $fechaFin])
            ->where('sede_id', $sede->id)
            ->pendientesDeRips()
            ->lockForUpdate()
            ->get();

        if ($procedimientosParaEnvio->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'fecha_inicio' => 'No hay procedimientos terminados o entregados pendientes de exportar en esta sede y período.',
            ]);
        }

        $nitObligado = trim((string) ($sede->empresa?->nit ?? ''));
        if ($nitObligado === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'sede_id' => 'La sede no tiene un NIT configurado para exportar RIPS.',
            ]);
        }

        app(\App\Services\PrepararResponsablesRips::class)->preparar($procedimientosParaEnvio, $sede);

        $envio = app(\App\Services\RegistrarEnvioRips::class)->registrar([
            'sede_id' => $sede->id,
            'user_id' => $request->user()->id,
            'fecha_inicio' => $fechaInicio->toDateString(),
            'fecha_fin' => $fechaFin->toDateString(),
        ], $validated['numero_factura'] ?? null);

        Procedimiento::query()->whereKey($procedimientosParaEnvio->modelKeys())
            ->update(['rips_procesado_at' => now(), 'rips_envio_id' => $envio->id]);

        $procedimientos = $procedimientosParaEnvio
            ->groupBy('orden.paciente_id')
            ->values()
            ->map(function ($usuarios, $index) {
                $paciente = $usuarios->first()->orden->paciente;

                return [
                    'tipoDocumentoIdentificacion' => $paciente->tipo_documento->cod_rips,
                    'numDocumentoIdentificacion' => $paciente->numero_documento,
                    'tipoUsuario' => '04',
                    'fechaNacimiento' => $paciente->fecha_nacimiento->format('Y-m-d'),
                    'codSexo' => $paciente->sexo_rips,
                    'codPaisResidencia' => $paciente->cod_pais_residencia ?? '170',
                    'codMunicipioResidencia' => $paciente->cod_municipio_residencia ?? '11001',
                    'codZonaTerritorialResidencia' => $paciente->cod_zona_territorial_residencia ?? '01',
                    'incapacidad' => $paciente->incapacidad ?? 'NO',
                    'codPaisOrigen' => $paciente->cod_pais_origen ?? '170',
                    'consecutivo' => $index + 1,
                    'servicios' => [
                        'procedimientos' => $usuarios->values()->map(function ($procedimiento, $index) {
                            return [
                                'codPrestador' => $procedimiento->sede->codigo_prestador,
                                'fechaInicioAtencion' => $procedimiento->fecha->format('Y-m-d H:i'),
                                'idMIPRES' => '',
                                'numAutorizacion' => null,
                                'codProcedimiento' => $procedimiento->examen->cup,
                                'viaIngresoServicioSalud' => $procedimiento->codigo_via_ingreso,
                                'modalidadGrupoServicioTecSal' => $procedimiento->codigo_modalidad,
                                'grupoServicios' => $procedimiento->servicioHabilitado->codigo_grupo ?? '03',
                                'codServicio' => $procedimiento->codigo_servicio,
                                'finalidadTecnologiaSalud' => $procedimiento->codigo_finalidad,
                                'tipoDocumentoIdentificacion' => $procedimiento->empleado->tipo_documento->cod_rips,
                                'numDocumentoIdentificacion' => $procedimiento->empleado->numero_documento,
                                'codDiagnosticoPrincipal' => $procedimiento->diagnosticoPrincipal?->codigo,
                                'codDiagnosticoRelacionado' => $procedimiento->diagnosticoRelacionado?->codigo,
                                'codComplicacion' => null,
                                'vrServicio' => 0,
                                'conceptoRecaudo' => '05',
                                'valorPagoModerador' => 0,
                                'numFEVPagoModerador' => '',
                                'consecutivo' => $index + 1,
                            ];
                        }),
                    ],
                ];
            });

        $json = json_encode([
            'numDocumentoIdObligado' => explode('-', $nitObligado, 2)[0],
            'numFactura' => $envio->numero_factura,
            'tipoNota' => 'RS',
            'numNota' => date('Ym'),
            'usuarios' => $procedimientos,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $procedimientosParaEnvio->groupBy('orden_id')->each(function ($procedimientosOrden) use ($sede) {
            app(\App\Services\TrasladarPendientesRips::class)->trasladar($procedimientosOrden->first()->orden, $sede->id);
        });

        return [$procedimientos, $json, $envio];
    });
    $fileName = 'rips_'.$envio->numero_factura.'.json';

    \App\Services\RegistrarActividad::registrar('rips.descargados', $sede, [
        'rips_envio_id' => $envio->id,
        'numero_factura' => $envio->numero_factura,
        'fecha_inicio' => $fechaInicio->toDateString(),
        'fecha_fin' => $fechaFin->toDateString(),
        'cantidad_usuarios' => $procedimientos->count(),
        'cantidad_procedimientos' => (int) $procedimientos->sum(fn ($usuario) => $usuario['servicios']['procedimientos']->count()),
    ]);

    return response($json, 200)
        ->header('Content-Type', 'application/json')
        ->header('Content-Disposition', 'attachment; filename="'.$fileName.'"');
}
}
