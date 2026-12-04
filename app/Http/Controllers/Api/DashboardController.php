<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empleado;
use App\Services\ControlSede;
use App\Services\ResumenDashboard;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, ResumenDashboard $resumen)
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $sedeId = $request->user()->hasRole('admin')
            ? null
            : ControlSede::autorizarSedeActiva($request)->id;
        $ordenes = $resumen->ordenes(null)
            ->when($sedeId !== null, fn ($query) => $query->where('sede_id', $sedeId))
            ->paginate($request->integer('per_page', 5));

        return response()->json([
            ...$resumen->calcular($sedeId),
            'ordenes' => $ordenes->items(),
            'ordenesMeta' => [
                'current_page' => $ordenes->currentPage(),
                'last_page' => $ordenes->lastPage(),
                'per_page' => $ordenes->perPage(),
                'total' => $ordenes->total(),
            ],
            'empleado' => Empleado::where('user_id', $request->user()->id)->first(),
        ])->header('Cache-Control', 'no-store');
    }
}
