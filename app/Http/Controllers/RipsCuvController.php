<?php

namespace App\Http\Controllers;

use App\Models\RipsEnvio;
use App\Services\ControlSede;
use App\Services\RegistrarCuvRips;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RipsCuvController extends Controller
{
    public function index(Request $request)
    {
        $sede = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $filtros = $request->validate([
            'busqueda' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(['registrado', 'pendiente'])],
        ]);
        $busqueda = trim($filtros['busqueda'] ?? '');
        $estado = $filtros['estado'] ?? null;
        $envios = RipsEnvio::query()->with('sede')->withCount('procedimientos')
            ->when($sede, fn ($query) => $query->where('sede_id', $sede->id))
            ->when($busqueda !== '', fn ($query) => $query->where(function ($query) use ($busqueda) {
                $query->where('numero_factura', 'like', '%'.strtoupper($busqueda).'%')
                    ->orWhere('cuv', 'like', '%'.strtolower($busqueda).'%');
            }))
            ->when($estado === 'registrado', fn ($query) => $query->whereNotNull('cuv'))
            ->when($estado === 'pendiente', fn ($query) => $query->whereNull('cuv'))
            ->latest('id')->paginate(20)->withQueryString();

        return view('reportes.cuv.index', compact('envios', 'sede'));
    }

    public function show(Request $request, RipsEnvio $envio)
    {
        if (! $request->user()->hasRole('admin')) {
            $sede = ControlSede::autorizarSedeActiva($request);
            abort_unless((int) $envio->sede_id === (int) $sede->id, 403);
        }

        $envio->load(['sede.empresa', 'usuario', 'registradoPor']);
        $procedimientos = $envio->procedimientos()->with(['orden.paciente', 'examen'])
            ->orderBy('orden_id')->orderBy('id')->paginate(25)->withQueryString();

        return view('reportes.cuv.show', compact('envio', 'procedimientos'));
    }

    public function store(Request $request, RegistrarCuvRips $registrar)
    {
        $sede = $request->user()->hasRole('admin') ? null : ControlSede::autorizarSedeActiva($request);
        $validated = $request->validate([
            'respuesta_validacion' => ['required', 'string', 'max:262144', 'json'],
            'envio_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'respuesta_validacion.json' => 'Pegue el contenido JSON de la respuesta de validación recibida del Ministerio.',
        ]);
        $respuesta = json_decode($validated['respuesta_validacion'], true, flags: JSON_THROW_ON_ERROR);
        $numeroFactura = is_array($respuesta) ? ($respuesta['NumFactura'] ?? null) : null;
        $envio = is_string($numeroFactura) ? RipsEnvio::query()
            ->when($sede, fn ($query) => $query->where('sede_id', $sede->id))
            ->where('numero_factura', strtoupper(trim($numeroFactura)))->first() : null;

        if (! $envio) {
            throw ValidationException::withMessages([
                'respuesta_validacion' => 'No se encontró un envío accesible con el número de factura de esta respuesta.',
            ]);
        }

        if (isset($validated['envio_id']) && (int) $validated['envio_id'] !== (int) $envio->id) {
            throw ValidationException::withMessages([
                'respuesta_validacion' => 'El número de factura de la respuesta no corresponde al envío que está consultando.',
            ]);
        }

        $envio = $registrar->registrar($envio, $respuesta, $request->user());
        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'CUV asociado a los procedimientos del envío.',
                'numero_factura' => $envio->numero_factura,
                'cuv' => $envio->cuv,
            ]);
        }

        return redirect()->route('reportes.cuv.show', $envio)->with('success', 'CUV registrado para la factura '.$envio->numero_factura.' y asociado a todos sus procedimientos enviados.');
    }
}
