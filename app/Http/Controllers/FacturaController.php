<?php

namespace App\Http\Controllers;

use App\Models\Convenio;
use App\Models\Examen;
use App\Models\Factura;
use App\Models\Procedimiento;
use App\Models\Persona;
use App\Models\Orden;
use App\Models\Sede;
use App\Models\User;

use App\Estado;
use App\Services\ControlSede;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FacturaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Factura::with('pagador');
        if (! $request->user()->hasRole('admin')) {
            $sede = ControlSede::autorizarSedeActiva($request);
            $query->where('sede_id', $sede->id);
        }

        $filters = $request->validate(['busqueda' => 'nullable|string|max:100', 'fecha_inicio' => 'nullable|date', 'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio', 'balance_sede_id' => 'nullable|integer|exists:sedes,id', 'vendedor_id' => 'nullable|integer|exists:users,id']);
        $busqueda = trim($filters['busqueda'] ?? '');
        $facturas = $query
            ->when($busqueda !== '', function ($query) use ($busqueda) {
                $query->where(function ($query) use ($busqueda) {
                    $query->where('numero', 'like', "%{$busqueda}%")
                        ->orWhere('estado', 'like', "%{$busqueda}%")
                        ->orWhereHasMorph('pagador', [Persona::class], function ($pagador) use ($busqueda) {
                            $pagador->where('numero_documento', 'like', "%{$busqueda}%")
                                ->orWhere('primer_nombre', 'like', "%{$busqueda}%")
                                ->orWhere('segundo_nombre', 'like', "%{$busqueda}%")
                                ->orWhere('primer_apellido', 'like', "%{$busqueda}%")
                                ->orWhere('segundo_apellido', 'like', "%{$busqueda}%");
                        })
                        ->orWhereHasMorph('pagador', [Convenio::class], function ($pagador) use ($busqueda) {
                            $pagador->where('razon_social', 'like', "%{$busqueda}%")
                                ->orWhere('numero_documento', 'like', "%{$busqueda}%");
                        });
                });
            })
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();
        $fechaInicio = $filters['fecha_inicio'] ?? now()->startOfMonth()->toDateString();
        $fechaFin = $filters['fecha_fin'] ?? now()->toDateString();
        $balanceQuery = Orden::whereBetween('created_at', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59'])->where('abono', '>', 0);
        if (! $request->user()->hasRole('admin')) $balanceQuery->where('sede_id', $sede->id);
        elseif (! empty($filters['balance_sede_id'])) $balanceQuery->where('sede_id', $filters['balance_sede_id']);
        if (! empty($filters['vendedor_id'])) $balanceQuery->where('user_id', $filters['vendedor_id']);
        $totalAbonos = (clone $balanceQuery)->sum('abono');
        $sedes = $request->user()->hasRole('admin') ? Sede::orderBy('nombre')->get() : collect();
        $vendedores = User::whereIn('id', (clone $balanceQuery)->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->get(['id', 'name']);
        return view('facturas.index', compact('facturas', 'fechaInicio', 'fechaFin', 'totalAbonos', 'sedes', 'vendedores'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Persona $persona)
    {

        $convenios = Convenio::orderBy('razon_social')->get();
        $ordenes = \App\Models\Orden::with(['paciente', 'procedimientos' => function($query) {
            $query->whereIn('estado', [Estado::TERMINADO, Estado::ENTREGADO])
                  ->whereNull('factura_id')
                  ->with('examen');
            }])
            ->where('paciente_id', $persona->id)
            ->get();

        return view('facturas.create', compact('ordenes','convenios', 'persona'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {

        $validacion = $request->validate([
            'paciente_id' => 'required|exists:personas,id',
            'pagador_type' => 'required|in:persona,convenio',
            'numero_factura' => 'required|unique:facturas,numero',
            'procedimientos' => 'required|array',
            'subtotal' => 'required|numeric',
            'total' => 'required|numeric',
        ]);


        $facturaData = [
            'paciente_id' => $validacion['paciente_id'],
            'pagador_type' => $validacion['pagador_type'],
            'pagador_id' => $validacion['pagador_type'] === 'persona' ? $validacion['paciente_id'] : null,
            'numero' => $validacion['numero_factura'],
            'sede_id' => session('sede')->id,
            'subtotal' => $validacion['subtotal'],
            'total' => $validacion['total'],
            'fecha_emision' => Carbon::now(),
            'fecha_vencimiento' => Carbon::now()->addDays(30),
        ];

        dd($facturaData);
        $factura = Factura::create($facturaData);
        return redirect()->route('facturas.show', $factura);
    }

    /**
     * Display the specified resource.
     */
    public function show(Factura $factura)
    {
        if (! request()->user()->hasRole('admin')) {
            $sede = ControlSede::autorizarSedeActiva(request());
            abort_unless((int) $factura->sede_id === (int) $sede->id, 403);
        }

        $factura->load(['pagador', 'mediosPago', 'sede', 'resolucion']);
        return view('facturas.show', compact('factura'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Factura $factura)
    {
        //
    }


}
