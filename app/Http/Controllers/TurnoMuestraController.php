<?php

namespace App\Http\Controllers;

use App\Estado;
use App\Models\Procedimiento;
use App\Models\Sede;
use App\Services\ControlSede;
use App\Services\RegistrarActividad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TurnoMuestraController extends Controller
{
    public function prioridad(Request $request, Procedimiento $procedimiento)
    {
        ControlSede::autorizarProcedimiento($request, $procedimiento);
        $validated = $request->validate(['urgente' => ['required', 'boolean']]);

        DB::transaction(function () use ($request, $procedimiento, $validated) {
            // Una sola operación de cola por sede, incluso desde sesiones distintas.
            Sede::whereKey($procedimiento->sede_id)->lockForUpdate()->firstOrFail();
            $procedimiento = Procedimiento::whereKey($procedimiento->id)->lockForUpdate()->firstOrFail();
            ControlSede::autorizarProcedimiento($request, $procedimiento);
            abort_if($procedimiento->estado !== Estado::PENDIENTE->value, 409, 'El procedimiento ya no está pendiente de muestra. Actualice la cola.');

            $prioridad = $validated['urgente']
                ? ((int) Procedimiento::where('sede_id', $procedimiento->sede_id)->pendientesDeMuestra()->max('prioridad_muestra')) + 1
                : 0;
            $procedimiento->forceFill(['prioridad_muestra' => $prioridad])->save();
            RegistrarActividad::registrar('procedimiento.prioridad_muestra_actualizada', $procedimiento, [
                'urgente' => (bool) $validated['urgente'],
            ]);
        }, 3);

        return redirect()->route('procedimientos', ['estado' => Estado::PENDIENTE->value])
            ->with('success', $validated['urgente']
                ? 'Procedimiento urgente movido al frente de la cola.'
                : 'Urgencia retirada. El procedimiento vuelve a su orden de registro.');
    }

    public function atender(Request $request, Procedimiento $procedimiento)
    {
        ControlSede::autorizarProcedimiento($request, $procedimiento);

        DB::transaction(function () use ($request, $procedimiento) {
            Sede::whereKey($procedimiento->sede_id)->lockForUpdate()->firstOrFail();
            $siguiente = Procedimiento::where('sede_id', $procedimiento->sede_id)
                ->pendientesDeMuestra()->ordenDeMuestra()->lockForUpdate()->first();

            abort_if(! $siguiente || ! $siguiente->is($procedimiento), 409, 'La cola cambió. Actualícela para atender el siguiente turno.');
            ControlSede::autorizarProcedimiento($request, $siguiente);
            $siguiente->estado = Estado::MUESTRA->value;
            $siguiente->save();
            $siguiente->observaciones()->create(['observacion' => 'Inicio de toma de muestra según turno.']);
            RegistrarActividad::registrar('procedimiento.turno_muestra_atendido', $siguiente);
        }, 3);

        return redirect()->route('procedimientos.show', $procedimiento)
            ->with('success', 'Turno atendido. Se inició la toma de muestra.');
    }
}
