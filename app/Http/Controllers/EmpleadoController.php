<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Sede;
use App\Services\ControlSede;
use App\Services\ResumenDashboard;
use Illuminate\Http\Request;

class EmpleadoController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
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
    public function show(Empleado $empleado)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Empleado $empleado)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Empleado $empleado)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Empleado $empleado)
    {
        //
    }

    public function dashboard(Request $request, ResumenDashboard $resumen)
    {
        $usuario = $request->user();
        if (! $request->session()->has('sede') && ! $usuario->hasRole('admin')) {
            return redirect()->route('dashboard')
                ->with('error', 'Selecciona una sede para continuar.');
        }

        $sedeId = $usuario->hasRole('admin')
            ? null
            : ControlSede::autorizarSedeActiva($request)->id;
        $empleado = Empleado::where('user_id', $usuario->id)->first();
        $ordenes = $resumen->ordenes($sedeId)
            ->paginate(5)->withQueryString();

        return view('dashboard', compact('empleado', 'ordenes'));
    }

    public function resumenDashboard(Request $request, ResumenDashboard $resumen)
    {
        $sedeId = $request->user()->hasRole('admin')
            ? null
            : ControlSede::autorizarSedeActiva($request)->id;

        return response()->view('dashboard.resumen', $resumen->calcular($sedeId))
            ->header('Cache-Control', 'no-store');
    }

    public function select()
    {
        $usuario = auth()->user();
        $empleado = Empleado::where('user_id', $usuario->id)->first();
        $sedes = $usuario->hasRole('admin')
            ? Sede::orderBy('nombre')->get()
            : $empleado->sedes;

        return view('sedes.select', compact('empleado', 'sedes'));
    }
}
