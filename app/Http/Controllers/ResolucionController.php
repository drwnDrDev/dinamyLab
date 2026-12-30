<?php

namespace App\Http\Controllers;

use App\Models\Factura;
use App\Models\Resolucion;
use App\Models\Sede;
use Illuminate\Http\Request;

class ResolucionController extends Controller
{
    public function index()
    {
        $resoluciones = Resolucion::with('uso')
            ->withCount('facturas')
            ->orderByDesc('id')
            ->paginate(20);

        return view('resoluciones.index', compact('resoluciones'));
    }

    public function create()
    {
        $resolucion = new Resolucion;
        $sedes = Sede::orderBy('nombre')->get();

        return view('resoluciones.create', compact('resolucion', 'sedes'));
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        $sede = Sede::findOrFail($data['sede_id']);
        unset($data['sede_id']);
        $sede->resoluciones()->create($data);

        return redirect()->route('resoluciones.index')->with('success', 'Resolución creada exitosamente.');
    }

    public function show(Resolucion $resolucion)
    {
        $resolucion->load('uso')->loadCount('facturas');

        return view('resoluciones.show', compact('resolucion'));
    }

    public function edit(Resolucion $resolucion)
    {
        $resolucion->load('uso');
        $sedes = Sede::orderBy('nombre')->get();

        return view('resoluciones.edit', compact('resolucion', 'sedes'));
    }

    public function update(Request $request, Resolucion $resolucion)
    {
        $data = $this->validatedData($request);
        $sede = Sede::findOrFail($data['sede_id']);
        unset($data['sede_id']);

        $resolucion->fill($data);
        $resolucion->uso()->associate($sede);
        $resolucion->save();

        return redirect()->route('resoluciones.show', $resolucion)->with('success', 'Resolución actualizada exitosamente.');
    }

    public function destroy(Resolucion $resolucion)
    {
        if (Factura::where('resolucion_id', $resolucion->id)->exists()) {
            return redirect()->route('resoluciones.show', $resolucion)
                ->with('error', 'No se puede eliminar una resolución que ya tiene facturas asociadas.');
        }

        $resolucion->delete();

        return redirect()->route('resoluciones.index')->with('success', 'Resolución eliminada exitosamente.');
    }

    private function validatedData(Request $request): array
    {
        $rules = [
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'prefijo' => ['nullable', 'string', 'max:10'],
            'res_facturacion' => ['nullable', 'string', 'max:255'],
            'incio_facturacion' => ['nullable', 'integer', 'min:0'],
            'fin_facturacion' => ['nullable', 'integer', 'min:0'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date'],
            'activa' => ['required', 'boolean'],
        ];

        if ($request->filled('incio_facturacion')) {
            $rules['fin_facturacion'][] = 'gte:incio_facturacion';
        }
        if ($request->filled('fecha_inicio')) {
            $rules['fecha_fin'][] = 'after_or_equal:fecha_inicio';
        }

        return $request->validate($rules);
    }
}
