<?php

namespace App\Http\Controllers;


use App\Models\Persona;
use App\Models\Pais;
use App\Models\Municipio;
use Illuminate\Http\Request;
use App\Http\Requests\StorePersonaRequest;
use App\Http\Requests\UpdatePersonaFieldRequest;
use App\Http\Requests\UpdatePersonaRequest;
use App\Models\Procedimiento;
use App\Models\Telefono;
use App\Models\TipoAfiliacion;
use App\Models\TipoDocumento as ModeloTipoDocumento;
use App\Services\GuardarPersona;
use App\Services\ControlSede;

class PersonaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $sexo = $request->input('sexo');

        if (is_string($sexo)) {
            $request->merge(['sexo' => strtoupper(trim($sexo))]);
        }

        $filters = $request->validate([
            'busqueda' => 'nullable|string|max:100',
            'sexo' => 'nullable|exists:sexos,codigo',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'eps' => 'nullable|string|max:255',
        ]);
        $busqueda = trim($filters['busqueda'] ?? '');
        $query = Persona::query()
            ->with(['direccion.municipio', 'afiliacionSalud', 'tipo_documento', 'sexoCatalogo'])
            // Conteo y fecha de la última orden para el listado (solo agrega columnas al SELECT)
            ->withCount('ordenes')
            ->withMax('ordenes', 'created_at');

        if ($busqueda !== '') {
            $query->where(function ($query) use ($busqueda) {
                $query->where('numero_documento', 'like', "%{$busqueda}%")
                    ->orWhere('primer_nombre', 'like', "%{$busqueda}%")
                    ->orWhere('segundo_nombre', 'like', "%{$busqueda}%")
                    ->orWhere('primer_apellido', 'like', "%{$busqueda}%")
                    ->orWhere('segundo_apellido', 'like', "%{$busqueda}%");
            });
        }

        $query->when($filters['sexo'] ?? null, fn ($query, $sexo) => $query->where('sexo', $sexo));
        $query->when($filters['municipio_id'] ?? null, fn ($query, $municipioId) => $query->whereHas(
            'direccion',
            fn ($direccion) => $direccion->where('municipio_id', $municipioId)
        ));
        $query->when($filters['eps'] ?? null, fn ($query, $eps) => $query->whereHas(
            'afiliacionSalud',
            fn ($afiliacion) => $afiliacion->where('eps', $eps)
        ));

        $personas = $query->orderByDesc('created_at')->paginate(25)->withQueryString();
        $municipios = Municipio::query()->orderBy('municipio')->get(['id', 'municipio']);
        $eps = \App\Models\AfiliacionSalud::query()
            ->whereNotNull('eps')
            ->where('eps', '!=', '')
            ->distinct()
            ->orderBy('eps')
            ->pluck('eps');

        return view('personas.index', compact('personas', 'municipios', 'eps'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {

        return view('personas.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePersonaRequest $request)
    {
        $validated = $request->validated();
      
        $persona = GuardarPersona::guardar($request->all());
        return redirect()->route('personas.show', $persona)->with('success', 'Persona creada correctamente');


    }

    /**
     * Display the specified resource.
     */
    public function show(Persona $persona)
    {
        $request = request();
        $sede = request()->user()->hasRole('admin')
            ? null
            : ControlSede::autorizarSedeActiva(request());

        $persona->load(['direccion.municipio', 'telefonos', 'email', 'redesSociales', 'afiliacionSalud','ordenes']);
        $ordenesIds = $persona->ordenes()->pluck('id');

        if ($ordenesIds->isEmpty()) {
            $procedimientos = collect(); // Colección vacía
        } else {
            $procedimientos = Procedimiento::when($sede, fn ($query) => $query->where('sede_id', $sede->id))
                ->whereIn('orden_id', $ordenesIds)
                ->with(['orden', 'examen'])
                ->get()
                ->when(request()->user()->hasRole('agente'), fn ($items) => $items->filter(fn ($item) => $item->tieneResultadosPublicados()))
                ->groupBy('estado');
        }



        \App\Services\RegistrarActividad::registrar('paciente.historia_consultada', $persona, ['origen' => 'personas.show']);

        $puedeEditar = $request->user()->hasRole('admin') || $request->user()->can('editar_persona');
        $municipios = $puedeEditar ? Municipio::query()->orderBy('municipio')->get(['id', 'municipio', 'departamento']) : collect();
        $tiposDocumento = $request->user()->hasRole('admin')
            ? ModeloTipoDocumento::query()->where('es_paciente', true)->orderBy('nombre')->get(['id', 'nombre'])
            : collect();
        $tiposAfiliacion = $puedeEditar
            ? TipoAfiliacion::query()->orderBy('nombre')->get(['codigo', 'nombre'])
            : collect();

        return view('personas.show', compact('persona', 'procedimientos', 'puedeEditar', 'municipios', 'tiposDocumento', 'tiposAfiliacion'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Persona $persona)
    {
        return view('personas.edidt', compact('persona'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePersonaRequest $request, Persona $persona)
    {
        $validated = $request->validated();

        $persona->update(\Illuminate\Support\Arr::except($validated, ['telefono']));

        if ($request->filled('telefono')) {
            $persona->telefonos()->updateOrCreate(
                ['numero' => $validated['telefono']],
                ['numero' => $validated['telefono']]
            );
        }

        \App\Services\RegistrarActividad::registrar('paciente.actualizado', $persona, ['campos' => array_keys($validated)]);

        return redirect()->route('personas.show', $persona)->with('success', 'Paciente actualizado correctamente.');
    }

    public function updateField(UpdatePersonaFieldRequest $request, Persona $persona, string $campo)
    {
        $valor = $request->validated($campo);

        if (in_array($campo, [
            'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido',
            'fecha_nacimiento', 'sexo', 'tipo_documento_id', 'numero_documento',
        ], true)) {
            $persona->update([$campo => $valor]);
        } elseif (in_array($campo, ['municipio_id', 'direccion'], true)) {
            $direccion = $persona->direccion()->firstOrNew();
            $direccion->{$campo} = $valor;
            $direccion->save();
        } elseif (in_array($campo, ['eps', 'tipo_afiliacion'], true)) {
            if ($campo === 'tipo_afiliacion' && ! $persona->afiliacionSalud()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'tipo_afiliacion' => 'Registra la EPS antes de seleccionar el tipo de afiliación.',
                ]);
            }
            $persona->afiliacionSalud()->updateOrCreate([], [$campo => $valor]);
        } elseif ($campo === 'telefono') {
            $telefono = $persona->telefonos()->first();
            if ($valor === null) {
                $telefono?->delete();
            } else {
                $telefono ??= $persona->telefonos()->make();
                $telefono->numero = $valor;
                $telefono->save();
            }
        }

        \App\Services\RegistrarActividad::registrar('paciente.actualizado', $persona, ['campos' => [$campo]]);

        return redirect()->route('personas.show', $persona)->with('success', 'Información del paciente actualizada.');
    }

    public function updateTelefono(UpdatePersonaFieldRequest $request, Persona $persona, Telefono $telefono)
    {
        abort_unless($persona->telefonos()->whereKey($telefono->id)->exists(), 404);
        $valor = $request->validated('telefono');

        if ($valor === null) {
            $telefono->delete();
        } else {
            $telefono->numero = $valor;
            $telefono->save();
        }

        \App\Services\RegistrarActividad::registrar('paciente.actualizado', $persona, ['campos' => ['telefono']]);

        return redirect()->route('personas.show', $persona)->with('success', 'Teléfono actualizado.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Persona $persona)
    {
        $persona->delete();

        return redirect()->route('personas')->with('success', 'Paciente eliminado correctamente.');
    }
}
