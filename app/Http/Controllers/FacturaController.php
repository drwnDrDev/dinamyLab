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

        $filters = $request->validate([
            'busqueda' => 'nullable|string|max:100',
            'balance_tipo' => 'nullable|in:dia,periodo',
            'balance_dia' => 'nullable|date_format:Y-m-d',
            'balance_desde' => 'nullable|date_format:Y-m-d\\TH:i',
            'balance_hasta' => 'nullable|date_format:Y-m-d\\TH:i|after_or_equal:balance_desde',
            'balance_sede_id' => 'nullable|integer|exists:sedes,id',
            'balance_usuario_id' => 'nullable|integer|exists:users,id',
        ]);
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
        $balanceTipo = $filters['balance_tipo'] ?? 'periodo';
        if ($balanceTipo === 'dia') {
            $balanceDia = Carbon::parse($filters['balance_dia'] ?? now()->toDateString());
            $balanceDesde = $balanceDia->copy()->startOfDay();
            $balanceHasta = $balanceDia->copy()->endOfDay();
        } else {
            $balanceDesde = Carbon::parse($filters['balance_desde'] ?? now()->startOfMonth()->startOfDay()->format('Y-m-d\\TH:i'));
            $balanceHasta = Carbon::parse($filters['balance_hasta'] ?? now()->format('Y-m-d\\TH:i'))->endOfMinute();
            $balanceDia = Carbon::parse($filters['balance_dia'] ?? now()->toDateString());
        }
        $balanceQuery = Orden::whereBetween('created_at', [$balanceDesde, $balanceHasta])->where('abono', '>', 0);
        if (! $request->user()->hasRole('admin')) $balanceQuery->where('sede_id', $sede->id);
        elseif (! empty($filters['balance_sede_id'])) $balanceQuery->where('sede_id', $filters['balance_sede_id']);
        if (! empty($filters['balance_usuario_id'])) $balanceQuery->where('user_id', $filters['balance_usuario_id']);
        $totalAbonos = (clone $balanceQuery)->sum('abono');
        $sedes = $request->user()->hasRole('admin') ? Sede::orderBy('nombre')->get() : collect();
        $usuariosQuery = Orden::query()->whereNotNull('user_id');
        if (! $request->user()->hasRole('admin')) $usuariosQuery->where('sede_id', $sede->id);
        elseif (! empty($filters['balance_sede_id'])) $usuariosQuery->where('sede_id', $filters['balance_sede_id']);
        $usuarios = User::whereIn('id', $usuariosQuery->select('user_id')->distinct())->orderBy('name')->get(['id', 'name']);
        return view('facturas.index', compact('facturas', 'balanceTipo', 'balanceDia', 'balanceDesde', 'balanceHasta', 'totalAbonos', 'sedes', 'usuarios'));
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
