<?php

namespace App\Services;

use App\Estado;
use App\Models\Empleado;
use App\Models\Procedimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ResponsableProcedimiento
{
    public static function asignar(Procedimiento $procedimiento, Request $request, string $estado): void
    {
        if (! in_array($estado, [Estado::TERMINADO->value, Estado::ENTREGADO->value], true)) {
            return;
        }
        $usuario = $request->user();
        $seleccionado = $request->input('empleado_id');
        if (filled($seleccionado)) {
            abort_unless($usuario->hasRole('admin') || (int) $usuario->empleado?->id === (int) $seleccionado, 403);
            $empleado = Empleado::whereKey($seleccionado)
                ->whereHas('sedes', fn ($query) => $query->whereKey($procedimiento->sede_id))
                ->whereHas('user', fn ($query) => $query->role('prestador'))
                ->with('tipo_documento')->first();
            if (! $empleado || blank($empleado->numero_documento) || blank($empleado->tipo_documento?->cod_rips)) {
                throw ValidationException::withMessages(['empleado_id' => 'Seleccione un profesional de esta sede con identificación completa.']);
            }
            $procedimiento->empleado_id = $empleado->id;
        } elseif ($procedimiento->empleado_id === null && $usuario->hasRole('prestador')) {
            // El prestador que finaliza manualmente queda identificado sin inventar resultados.
            $procedimiento->empleado_id = $usuario->empleado?->id;
        }
    }

    public static function opciones(int $sedeId): Collection
    {
        if (! auth()->user()?->hasRole('admin')) {
            return collect();
        }

        return Empleado::whereHas('sedes', fn ($query) => $query->whereKey($sedeId))
            ->whereHas('user', fn ($query) => $query->role('prestador'))
            ->with('user')->orderBy('id')->get();
    }
}
