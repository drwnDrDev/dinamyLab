<?php

namespace App\Services;

use App\Estado;
use App\Models\Procedimiento;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuardarResultadoProcedimiento
{
    public function guardar(Procedimiento $procedimiento, array $valores, int $empleadoId, ?CarbonInterface $fecha = null): Procedimiento
    {
        return DB::transaction(function () use ($procedimiento, $valores, $empleadoId, $fecha) {
            $procedimiento = Procedimiento::whereKey($procedimiento->id)->lockForUpdate()->firstOrFail();
            abort_if(
                $procedimiento->bloqueadoPorRips() || $procedimiento->resultados_pdf_descargado_at !== null,
                409,
                'El procedimiento o sus resultados están bloqueados.'
            );

            $existentes = $procedimiento->resultado()->pluck('parametro_id')->all();
            $duplicados = array_intersect(array_keys($valores), $existentes);
            if ($duplicados !== []) {
                throw ValidationException::withMessages([
                    'resultados' => 'Ya existen resultados para los parámetros: '.implode(', ', $duplicados),
                ]);
            }

            EscogerReferencia::guardaResultado($valores, $procedimiento);
            if ($procedimiento->resultado()->exists()) {
                // Solo el primer registro fija la fecha clínica; las revisiones no la reemplazan.
                if ($existentes === []) {
                    $procedimiento->fecha = $fecha ?? now();
                }
                $procedimiento->estado = Estado::TERMINADO->value;
                $procedimiento->empleado_id = $empleadoId;
                $procedimiento->save();
            }

            return $procedimiento;
        }, 3);
    }
}
