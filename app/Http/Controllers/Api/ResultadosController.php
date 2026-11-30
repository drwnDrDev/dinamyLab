<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Models\Procedimiento;
use App\Models\Resultado;
use App\Http\Controllers\Controller;
use App\Services\ControlSede;
use App\Services\GuardarResultadoProcedimiento;

class ResultadosController extends Controller
{

public function index()
{
    $resultados = Resultado::with(['procedimiento', 'procedimiento.persona', 'procedimiento.examen'])->get();

    if ($resultados->isEmpty()) {
        return response()->json(['message' => 'No hay resultados disponibles'], 204);
    }

    return response()->json([
        "message" => "Resultados obtenidos",
         "data"=>  $resultados
    ], 200);
}

public function show($id)
{
    $resultado = Resultado::with(['procedimiento', 'procedimiento.persona', 'procedimiento.examen'])
                         ->find($id);

    if (!$resultado) {
        return response()->json(['message' => 'Resultado no encontrado'], 404);
    }

    return response()->json([
        "message" => "Resultado encontrado",
         "data"=>  $resultado
    ], 200);
}

    public function store(Request $request, Procedimiento $procedimiento, GuardarResultadoProcedimiento $guardarResultado)
    {
        ControlSede::autorizarProcedimiento($request, $procedimiento);
        $request->validate([
            'fecha_procedimiento' => ['nullable', 'date'],
            'resultados' => ['sometimes', 'array'],
        ]);
        $valores = $request->has('resultados')
            ? $request->input('resultados')
            : $request->except(['_token', 'submit', 'fecha_procedimiento']);
        $procedimiento = $guardarResultado->guardar(
            $procedimiento,
            $valores,
            (int) $request->user()->empleado->id,
            $request->date('fecha_procedimiento')
        );

        if ($request->isJson() || $request->expectsJson()) {
            return response()->json([
                'message' => 'Resultados guardados correctamente',
                'procedimiento_id' => $procedimiento->id,
                'estado' => $procedimiento->estado,
            ]);
        }

        return redirect()->route('resultados.show', $procedimiento)->with('success', 'Resultados guardados correctamente.');
    }

}
