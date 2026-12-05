<?php

namespace App\Services;

use App\Models\Procedimiento;
use App\Models\Sede;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PrepararResponsablesRips
{
    // Se ejecuta dentro de la transacción de exportación y con las filas bloqueadas.
    public function preparar(Collection $procedimientos, Sede $sede): void
    {
        $sinAsignar = $procedimientos->whereNull('empleado_id');
        if ($sinAsignar->isNotEmpty()) {
            $empleado = ResponsableProcedimiento::predeterminado();
            Procedimiento::withoutTimestamps(fn () => Procedimiento::whereKey($sinAsignar->modelKeys())
                ->whereNull('empleado_id')->update(['empleado_id' => $empleado->id]));
            foreach ($sinAsignar as $procedimiento) {
                $procedimiento->empleado_id = $empleado->id;
                $procedimiento->setRelation('empleado', $empleado);
            }
            RegistrarActividad::registrar('rips.responsable_asignado', $sede, [
                'empleado_id' => $empleado->id, 'cantidad' => $sinAsignar->count(),
            ]);
        }

        $incompletos = $procedimientos->filter(fn ($p) => ! $p->empleado
            || blank($p->empleado->numero_documento) || blank($p->empleado->tipo_documento?->cod_rips));
        if ($incompletos->isEmpty()) {
            return;
        }
        $errores = ['empleado_id' => 'No se generó el RIPS: '.$incompletos->count().' procedimiento(s) sin un profesional con tipo y número de documento. Complete la identificación del profesional asignado.'];
        foreach ($incompletos->take(20) as $procedimiento) {
            $motivo = 'complete la identificación del profesional asignado.';
            $errores['procedimientos.'.$procedimiento->id.'.empleado_id'] = 'Orden '.$procedimiento->orden->numero.', procedimiento #'.$procedimiento->id.': '.$motivo;
        }
        throw ValidationException::withMessages($errores);
    }
}
