<?php

namespace App\Http\Controllers;

use App\Estado;
use App\Models\Orden;
use App\Models\Examen;
use App\Models\IpsExterna;
use App\Models\Persona;
use App\Services\ElegirEmpresa;
use App\Services\SugerirNumeroOrden;
use App\Models\MetodoPago;
use App\Models\ValorRemision;
use App\Models\TipoDocumento;
use App\Http\Requests\OrdenStoreRequest;
use App\Models\ContactoEmergencia;
use Illuminate\Http\Request;
use App\Models\Procedimiento;
use App\Services\ControlSede;
use App\Services\CalcularPagoOrden;
use App\Services\PrepararRemision;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrdenController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $sede = $request->user()->hasRole('admin')
            ? $request->session()->get('sede')
            : ControlSede::autorizarSedeActiva($request);
        $filters = $request->validate([
            'busqueda' => 'nullable|string|max:100',
            'estado' => 'nullable|in:pendiente,completada',
        ]);
        $busqueda = trim($filters['busqueda'] ?? '');
        $query = Orden::with('paciente.tipo_documento')
            // Exámenes de la orden y cuántos están listos (mismos estados finales que Orden::sincronizarEstado)
            ->withCount([
                'procedimientos',
                'remisiones',
                'remisiones as remisiones_listas_count' => fn ($query) => $query->whereIn('estado', [
                    Estado::TERMINADO->value,
                    Estado::ENTREGADO->value,
                    Estado::ANULADO->value,
                ]),
                'procedimientos as procedimientos_listos_count' => fn ($query) => $query->whereIn('estado', [
                    Estado::TERMINADO->value,
                    Estado::ENTREGADO->value,
                    Estado::ANULADO->value,
                ]),
            ])
            ->when(! $request->user()->hasRole('admin'), fn ($query) => $query->where('sede_id', $sede->id));

        if ($busqueda !== '') {
            $query->where(function ($query) use ($busqueda) {
                $query->where('numero', 'like', "%{$busqueda}%")
                    ->orWhereHas('paciente', function ($paciente) use ($busqueda) {
                        $paciente->where('numero_documento', 'like', "%{$busqueda}%")
                            ->orWhere('primer_nombre', 'like', "%{$busqueda}%")
                            ->orWhere('segundo_nombre', 'like', "%{$busqueda}%")
                            ->orWhere('primer_apellido', 'like', "%{$busqueda}%")
                            ->orWhere('segundo_apellido', 'like', "%{$busqueda}%");
                    });
            });
        }

        $query->when(($filters['estado'] ?? null) === 'pendiente', fn ($query) => $query->whereNull('terminada'));
        $query->when(($filters['estado'] ?? null) === 'completada', fn ($query) => $query->whereNotNull('terminada'));
        $ordenes = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        return view('ordenes.index', compact('ordenes'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Persona $persona = null)
    {

        $sede = ElegirEmpresa::elegirSede();
        if (!$sede) {
            return redirect()->route('dashboard')
                ->with('error', 'Selecciona una sede antes de crear una orden médica.');
        }
        $examenes = Examen::all();
        $orden_numero = SugerirNumeroOrden::paraSede($sede->id);
        return view('ordenes.create', compact('examenes', 'orden_numero', 'persona'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(OrdenStoreRequest $request)
    {

        $request->validated(); // Validar los datos del formulario
        $sede = ElegirEmpresa::elegirSede();

        if (!$sede) {
            return redirect()->back()->withErrors(['sede' => 'No se ha seleccionado una sede.'])->withInput();
        }
        ControlSede::autorizarSedeActiva($request);

        $paciente = Persona::findOrFail($request->input('paciente_id'));

        if (!$paciente) {
            return redirect()->back()->withErrors(['paciente' => 'Paciente no encontrado.'])->withInput();
        }

        // Consolidar los exámenes solicitados en una sola pasada
        $examenesSolicitados = collect($request->validated('examenes'))
            ->mapWithKeys(fn ($examen) => [(int) $examen['id'] => (int) $examen['cantidad']]);

        if ($examenesSolicitados->isEmpty()) {
            return redirect()->back()->withErrors(['examenes' => 'Debe seleccionar al menos un examen.'])->withInput();
        }

        $examenesData = Examen::whereIn('id', $examenesSolicitados->keys())->get()->keyBy('id');

        $contactoEmergencia = null;
        if ($request->input('acompaniante_id')) {
            $acompaniante = Persona::findOrFail($request->input('acompaniante_id'));
            if ($acompaniante) {
                $contactoEmergencia = ContactoEmergencia::updateOrCreate(
                    ['acompanante_id'=>$acompaniante->id, 'paciente_id' => $paciente->id],
                    [
                        'parentesco' => $request->input('parentesco_acompaniante', 'Otro'),
                    ]
                );
            }
        } else {
            $acompaniante = null;
        }

        $ordenCreada =  DB::transaction(function () use ($request, $paciente,$contactoEmergencia, $examenesSolicitados, $examenesData, $sede) {

            $total = $examenesData->sum(function ($examen) use ($examenesSolicitados) {
                return $examen->valor * $examenesSolicitados[$examen->id];
            });

            $pago = CalcularPagoOrden::calcular($total, $request->input('descuento') ?? 0);
            $pago = CalcularPagoOrden::calcular($total, $pago['descuento'],
                $request->input('pago') === 'on' ? $pago['total_pagar'] : ($request->input('abono') ?? 0));

            $orden = Orden::create([
                'sede_id' => $sede->id, // Asumiendo que el usuario autenticado tiene una sede asociada
                'numero' => $request->input('numero_orden'),
                'user_id' => $request->user()->id,
                'paciente_id' => $paciente->id, // Usar el ID del paciente cargado

                'observaciones' => $request->input('observaciones'),
                'abono' => $pago['abono'],
                'descuento' => $pago['descuento'],
                'total' => $total,
            ]);
            $orden->examenes()->attach($examenesSolicitados->map(fn ($cantidad) => ['cantidad' => $cantidad])->all());
            $procedimientosParaInsertar = [];
            foreach ($examenesSolicitados as $examenId => $cantidad) {
                for ($i = 0; $i < $cantidad; $i++) {
                    $procedimientosParaInsertar[] = [
                        'orden_id' => $orden->id, // ID de la orden recién creada
                        'empleado_id' => $request->user()->empleado?->id, // ID del empleado/doctor autenticado
                        'examen_id' => $examenId,
                        'fecha' => now(),
                        'sede_id' => $sede->id,
                        'diagnostico_principal' => 'Z017',
                        'codigo_finalidad' => '15',
                        'codigo_modalidad' => '01',
                        'codigo_via_ingreso' => '01',
                        'contacto_emergencia_id' => $contactoEmergencia? $contactoEmergencia->id : null, // ID del contacto de emergencia si existe
                        'estado' => $request->boolean('pendiente_muestra') ? Estado::PENDIENTE->value : Estado::PROCESO->value, // Asumo que Estado::PROCESO es una constante o Enum
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            Procedimiento::insert($procedimientosParaInsertar);
            return $orden; // Retorna la orden creada para usarla fuera de la transacción
        }); // Fin de la transacción

        return response()->json(['data' => $ordenCreada], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Orden $orden)
    {
        ControlSede::autorizarOrden(request(), $orden);
        $orden->load([
            'paciente.tipo_documento', 'paciente.telefonos', 'examenes', 'procedimientos.examen', 'procedimientos.resultado', 'remisiones.ipsExterna', 'user',
            // telefonos y direccion de Sede recurren a la empresa: no se pueden precargar.
            'sede.empresa',
        ]);
        if (!$orden) {
            return redirect()->route('ordenes')->with('error', 'Orden médica no encontrada');
        }
        $mediosPago = MetodoPago::orderBy('nivel', 'desc')->get();
        return view('ordenes.show', compact('orden', 'mediosPago'));
    }

    /**
     * Actualiza el progreso de una remisión de la orden.
     */
    public function actualizarEstadoRemision(Request $request, Orden $orden, int $remision)
    {
        ControlSede::autorizarOrden($request, $orden);
        abort_unless($this->puedeCambiarEstadoRemisiones($request), 403);

        $datos = $request->validate(['estado' => ['required', Rule::enum(Estado::class)]]);
        DB::transaction(function () use ($orden, $remision, $datos) {
            Orden::whereKey($orden->id)->lockForUpdate()->firstOrFail();
            $orden->remisiones()->lockForUpdate()->findOrFail($remision)->update($datos);
        });

        return redirect()->route('ordenes.show', $orden)->with('success', 'Estado de la remisión actualizado.');
    }

    public function edit(Orden $orden)
    {
        ControlSede::autorizarOrden(request(), $orden);
        $orden->load(['paciente', 'examenes', 'procedimientos.resultado', 'remisiones.ipsExterna']);
        $examenes = Examen::query()->orderBy('nombre')->get(['id', 'nombre', 'cup', 'valor']);
        $ipsExternas = IpsExterna::query()->orderBy('nombre')->get(['id', 'nombre']);

        return view('ordenes.edit', compact('orden', 'examenes', 'ipsExternas'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Orden $orden)
    {
        ControlSede::autorizarOrden($request, $orden);
        $puedeCambiarEstadoRemisiones = $this->puedeCambiarEstadoRemisiones($request);

        $nuevasRemisiones = collect($request->input('nuevas_remisiones', []))
            ->filter(fn ($remision) => collect($remision)->contains(fn ($valor) => filled($valor)))
            ->all();
        $nuevosExamenes = collect($request->input('examenes_nuevos', []))
            ->filter(fn ($examen) => collect($examen)->contains(fn ($valor) => filled($valor)))
            ->all();
        $request->merge([
            'nuevas_remisiones' => $nuevasRemisiones,
            'examenes_nuevos' => $nuevosExamenes,
        ]);

        $examenesActuales = $orden->examenes()->pluck('examenes.id')->all();
        $remisionesActuales = $orden->remisiones()->pluck('id')->all();
        $validated = $request->validate([
            ...($request->user()->hasRole('admin') ? [
                'numero' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('ordenes_medicas', 'numero')
                        ->where('sede_id', $orden->sede_id)
                        ->ignore($orden->id),
                ],
                'estado_orden' => ['required', Rule::in(['pendiente', 'completada'])],
            ] : ['estado_orden' => ['prohibited']]),
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'abono' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999.99'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999.99'],
            'examenes' => $examenesActuales === [] ? ['nullable', 'array'] : ['required', 'array'],
            'examenes.*' => ['required', 'integer', 'min:0', 'max:255'],
            'examenes_nuevos' => ['nullable', 'array'],
            'examenes_nuevos.*.id' => ['required', 'integer', 'exists:examenes,id', 'distinct'],
            'examenes_nuevos.*.cantidad' => ['required', 'integer', 'min:1', 'max:255'],
            'remisiones' => $remisionesActuales === [] ? ['nullable', 'array'] : ['required', 'array'],
            'remisiones.*.id' => [
                'required',
                'distinct',
                'integer',
                Rule::exists('orden_remisiones', 'id')->where('orden_id', $orden->id),
            ],
            'remisiones.*.ips_externa_id' => ['nullable', 'integer', 'exists:ips_externas,id'],
            'remisiones.*.destino' => ['nullable', 'string', 'max:255'],
            'remisiones.*.estado' => $puedeCambiarEstadoRemisiones
                ? ['sometimes', Rule::enum(Estado::class)]
                : ['prohibited'],
            'remisiones.*.eliminar' => ['nullable', 'boolean'],
            'nuevas_remisiones' => ['nullable', 'array'],
        ] + PrepararRemision::reglas('nuevas_remisiones'));

        $idsExamenesEnviados = array_map('intval', array_keys($validated['examenes'] ?? []));
        if (array_diff($examenesActuales, $idsExamenesEnviados) !== [] || array_diff($idsExamenesEnviados, $examenesActuales) !== []) {
            throw ValidationException::withMessages([
                'examenes' => 'Actualice la lista de exámenes antes de guardar la orden.',
            ]);
        }

        $idsRemisionesEnviadas = collect($validated['remisiones'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (array_diff($remisionesActuales, $idsRemisionesEnviadas) !== [] || array_diff($idsRemisionesEnviadas, $remisionesActuales) !== []) {
            throw ValidationException::withMessages([
                'remisiones' => 'Actualice la lista de remisiones antes de guardar la orden.',
            ]);
        }

        $idsExamenesNuevos = collect($validated['examenes_nuevos'] ?? [])->pluck('id')->all();
        if (array_intersect($examenesActuales, $idsExamenesNuevos) !== []) {
            throw ValidationException::withMessages([
                'examenes_nuevos' => 'Un examen que ya está en la orden no se puede agregar de nuevo.',
            ]);
        }

        $cantidades = collect($validated['examenes'] ?? [])
            ->mapWithKeys(fn ($cantidad, $id) => [(int) $id => (int) $cantidad])
            ->only($examenesActuales);
        foreach ($validated['examenes_nuevos'] ?? [] as $examenNuevo) {
            $cantidades[(int) $examenNuevo['id']] = (int) $examenNuevo['cantidad'];
        }

        $remisionesEnviadas = collect($validated['remisiones'] ?? [])->keyBy('id');
        $remisionesNuevas = array_map(PrepararRemision::paraOrden(...), $validated['nuevas_remisiones'] ?? []);

        DB::transaction(function () use ($orden, $validated, $cantidades, $remisionesEnviadas, $remisionesNuevas) {
            $orden = Orden::query()->whereKey($orden->id)->lockForUpdate()->firstOrFail();
            $procedimientos = $orden->procedimientos()->lockForUpdate()->get()->groupBy('examen_id');
            $plantilla = $procedimientos->flatten()->first();
            $examenes = Examen::query()->whereIn('id', $cantidades->keys())->get()->keyBy('id');
            $cantidadesPivot = [];

            foreach ($cantidades as $examenId => $cantidad) {
                $existentes = $procedimientos->get($examenId, collect());
                $terminados = $existentes->filter(fn ($procedimiento) => in_array($procedimiento->estado, [
                    Estado::TERMINADO->value,
                    Estado::ENTREGADO->value,
                ], true) || $procedimiento->resultado()->exists());

                if ($cantidad < $terminados->count()) {
                    throw ValidationException::withMessages([
                        "examenes.{$examenId}" => "No se puede quitar este examen porque tiene {$terminados->count()} procedimiento(s) con resultados o terminados. Se conservan sus resultados; cree una nueva orden para solicitar otros exámenes.",
                    ]);
                }

                if ($cantidad < $existentes->count()) {
                    $procedimientoBloqueado = $existentes
                        ->reject(fn ($procedimiento) => $terminados->contains('id', $procedimiento->id))
                        ->filter(fn ($procedimiento) => $procedimiento->bloqueadoPorRips())
                        ->first();
                    if ($procedimientoBloqueado) {
                        throw ValidationException::withMessages([
                            "examenes.{$examenId}" => 'No se puede quitar un procedimiento que ya fue exportado a RIPS.',
                        ]);
                    }

                    $porQuitar = $existentes
                        ->reject(fn ($procedimiento) => $terminados->contains('id', $procedimiento->id))
                        ->take($existentes->count() - $cantidad);
                    $porQuitar->each->delete();
                } elseif ($cantidad > $existentes->count()) {
                    for ($i = $existentes->count(); $i < $cantidad; $i++) {
                        $orden->procedimientos()->create([
                            'examen_id' => $examenId,
                            'fecha' => now(),
                            'sede_id' => $orden->sede_id,
                            'diagnostico_principal' => $plantilla?->diagnostico_principal ?? 'Z017',
                            'diagnostico_relacionado' => $plantilla?->diagnostico_relacionado,
                            'codigo_servicio' => $plantilla?->codigo_servicio ?? 706,
                            'codigo_finalidad' => $plantilla?->codigo_finalidad ?? '15',
                            'codigo_modalidad' => $plantilla?->codigo_modalidad ?? '01',
                            'codigo_via_ingreso' => $plantilla?->codigo_via_ingreso ?? '01',
                            'estado' => Estado::PROCESO->value,
                        ]);
                    }
                }

                if ($cantidad > 0) {
                    $cantidadesPivot[$examenId] = ['cantidad' => $cantidad];
                }
            }

            $orden->examenes()->sync($cantidadesPivot);

            $totalRemisiones = 0;
            $cantidadRemisiones = 0;
            foreach ($orden->remisiones()->lockForUpdate()->get() as $remision) {
                $datos = $remisionesEnviadas->get($remision->id);
                if (! $datos || ! empty($datos['eliminar'])) {
                    $remision->delete();
                    continue;
                }

                $ipsExterna = ! empty($datos['ips_externa_id'])
                    ? IpsExterna::findOrFail($datos['ips_externa_id'])
                    : null;
                $destino = $ipsExterna?->nombre ?? trim($datos['destino'] ?? '');
                if ($destino === '') {
                    throw ValidationException::withMessages([
                        "remisiones.{$remision->id}.destino" => 'Indique el profesional o la IPS de destino.',
                    ]);
                }

                $cambioDestino = $remision->ips_externa_id != $ipsExterna?->id
                    || ($ipsExterna === null && $remision->destino !== $destino);
                $tarifa = $cambioDestino && $ipsExterna
                    ? ValorRemision::where('ips_externa_id', $ipsExterna->id)
                        ->whereHas('remision', fn ($query) => $query->where('cup', $remision->cup))->first()
                    : null;
                $remision->update([
                    'estado' => $datos['estado'] ?? $remision->estado,
                    'ips_externa_id' => $ipsExterna?->id,
                    'destino' => $destino,
                    'valor_remision_id' => $cambioDestino ? $tarifa?->id : $remision->valor_remision_id,
                    'valor_remitido' => $cambioDestino ? $tarifa?->valor_remitido : $remision->valor_remitido,
                ]);
                $totalRemisiones += (float) $remision->valor;
                $cantidadRemisiones++;
            }

            foreach ($remisionesNuevas as $datos) {
                $orden->remisiones()->create($datos);
                $totalRemisiones += (float) $datos['valor'];
                $cantidadRemisiones++;
            }

            $totalExamenes = $cantidades->sum(
                fn ($cantidad, $examenId) => (float) $examenes->get($examenId)?->valor * $cantidad
            );
            $total = $totalExamenes + $totalRemisiones;
            $descuento = array_key_exists('descuento', $validated) ? ($validated['descuento'] ?? 0) : $orden->descuento;
            $pago = CalcularPagoOrden::calcular($total, $descuento, $validated['abono'] ?? 0);

            if ($cantidades->sum() === 0 && $cantidadRemisiones === 0) {
                throw ValidationException::withMessages([
                    'examenes' => 'La orden debe conservar al menos un examen o una remisión.',
                ]);
            }

            $orden->update([
                ...(isset($validated['numero']) ? ['numero' => $validated['numero']] : []),
                'observaciones' => $validated['observaciones'] ?? null,
                'abono' => $pago['abono'],
                'descuento' => $pago['descuento'],
                'total' => $total,
                ...(isset($validated['estado_orden'])
                    ? ['terminada' => $validated['estado_orden'] === 'completada' ? now() : null]
                    : []),
            ]);
        });

        return redirect()->route('ordenes.show', $orden)->with('success', 'Orden actualizada correctamente.');
    }

    private function puedeCambiarEstadoRemisiones(Request $request): bool
    {
        return $request->user()?->hasAnyRole(['admin', 'prestador']) ?? false;
    }

    public function resultados(Orden $orden,Examen $examen)
    {

        $orden->load(['paciente', 'acompaniante', 'examenes']);
        return view('procedimientos.resultados', compact('orden', 'examen'));
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Orden $orden)
    {
        ControlSede::autorizarOrden(request(), $orden);
        abort_if(
            $orden->procedimientos()->get()->contains(fn (Procedimiento $procedimiento) => $procedimiento->bloqueadoPorRips()),
            409,
            'No se puede eliminar una orden con procedimientos exportados a RIPS.'
        );
        DB::transaction(function () use ($orden) {
            $orden->procedimientos()->get()->each->delete();
            $orden->delete();
        });

        return redirect()->route('ordenes')->with('success', 'Orden médica eliminada correctamente');
    }
}
