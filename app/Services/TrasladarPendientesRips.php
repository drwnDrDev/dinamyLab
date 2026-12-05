<?php

namespace App\Services;

use App\Estado;
use App\Models\Orden;
use App\Models\Procedimiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrasladarPendientesRips
{
    public function trasladar(Orden $origen, int $sedeId): ?Orden
    {
        return DB::transaction(function () use ($origen, $sedeId) {
            $origen = Orden::whereKey($origen->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $origen->sede_id === $sedeId, 409, 'La orden y los procedimientos deben pertenecer a la misma sede.');
            $pendientes = $origen->procedimientos()->where('sede_id', $sedeId)
                ->whereIn('estado', [Estado::PENDIENTE->value, Estado::MUESTRA->value, Estado::PROCESO->value])
                ->whereNull('rips_procesado_at')->whereNull('rips_envio_id')
                ->with('examen')->lockForUpdate()->get();
            if ($pendientes->isEmpty()) {
                return null;
            }

            $destino = $origen->ordenCopia()->withTrashed()->lockForUpdate()->first();
            if ($destino?->trashed()) {
                throw ValidationException::withMessages(['fecha_inicio' => 'La orden de continuación fue eliminada. Revise su restauración antes de exportar.']);
            }
            if (! $destino) {
                $destino = $origen->replicate(['numero', 'terminada', 'orden_origen_id']);
                $destino->forceFill([
                    'numero' => $this->numero($origen), 'orden_origen_id' => $origen->id,
                    'terminada' => null, 'total' => 0, 'abono' => 0, 'descuento' => 0,
                ])->save();
            }

            // Se conserva la identidad, fechas, prioridad, resultados parciales y observaciones.
            Procedimiento::withoutTimestamps(fn () => Procedimiento::whereKey($pendientes->modelKeys())->update(['orden_id' => $destino->id]));
            $destino->total = (float) $destino->total + $pendientes->sum(fn ($p) => (float) $p->examen->valor);
            $destino->save();
            foreach ([$origen, $destino] as $orden) {
                $cantidades = $orden->procedimientos()->select('examen_id')->selectRaw('COUNT(*) as cantidad')
                    ->groupBy('examen_id')->toBase()->get()
                    ->mapWithKeys(fn ($fila) => [$fila->examen_id => ['cantidad' => (int) $fila->cantidad]])->all();
                $orden->examenes()->sync($cantidades);
                $orden->sincronizarEstado();
            }
            RegistrarActividad::registrar('rips.pendientes_trasladados', $origen, [
                'orden_destino_id' => $destino->id, 'cantidad' => $pendientes->count(),
                'procedimientos' => $pendientes->modelKeys(),
            ]);

            return $destino;
        }, 3);
    }

    private function numero(Orden $origen): string
    {
        $sufijo = '';
        $consecutivo = 1;
        do {
            $numero = 'B-'.mb_substr((string) $origen->numero, 0, 253 - mb_strlen($sufijo)).$sufijo;
            $sufijo = '-'.$consecutivo++;
        } while (Orden::withTrashed()->where('sede_id', $origen->sede_id)->where('numero', $numero)->exists());

        return $numero;
    }
}
