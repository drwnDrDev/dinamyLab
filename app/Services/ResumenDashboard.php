<?php

namespace App\Services;

use App\Estado;
use App\Models\Orden;
use App\Models\Procedimiento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ResumenDashboard
{
    public function procedimientos(?int $sedeId): Builder
    {
        return Procedimiento::query()
            ->when($sedeId !== null, fn ($query) => $query->where('procedimientos.sede_id', $sedeId));
    }

    public function ordenes(?int $sedeId): Builder
    {
        return Orden::query()
            ->select(['id', 'numero', 'paciente_id', 'created_at', 'terminada'])
            ->when($sedeId !== null, fn ($query) => $query->whereHas(
                'procedimientos', fn ($query) => $query->where('sede_id', $sedeId)
            ))
            ->with('paciente:id,primer_nombre,primer_apellido')
            ->withCount('procedimientos')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function calcular(?int $sedeId): array
    {
        $base = $this->procedimientos($sedeId);

        // toBase evita hidratar un modelo por procedimiento: solo llegan agregados.
        $porEstado = (clone $base)->select('estado')->selectRaw('COUNT(*) as cantidad')
            ->groupBy('estado')->toBase()->get()
            ->mapWithKeys(fn ($fila) => [$fila->estado => (int) $fila->cantidad]);

        $conteosExamen = (clone $base)
            ->select('examen_id')
            ->selectRaw('COUNT(*) as cantidad')
            ->selectRaw('SUM(CASE WHEN procedimientos.estado = ? THEN 1 ELSE 0 END) as pendientes', [Estado::PROCESO->value])
            ->groupBy('examen_id')->toBase();

        // Resolver el nombre después de agrupar reduce el JOIN a una fila por examen.
        $porExamen = DB::query()->fromSub($conteosExamen, 'resumen')
            ->leftJoin('examenes', 'examenes.id', '=', 'resumen.examen_id')
            ->select('resumen.examen_id as id', 'examenes.nombre as examen', 'resumen.cantidad', 'resumen.pendientes')
            ->orderByDesc('resumen.cantidad')->orderBy('resumen.examen_id')->get();

        // Subconsulta en SQL: no se cargan las órdenes ni sus pacientes en memoria.
        $pacientes = Orden::query()
            ->whereIn('id', (clone $base)->select('orden_id'))
            ->distinct()->count('paciente_id');

        return [
            'totalProcedimientos' => (int) $porEstado->sum(),
            'totalPendientes' => $porEstado->get(Estado::PROCESO->value, 0),
            // Clave histórica de la API; el conteo de pacientes es acumulado.
            'pacientesHoy' => $pacientes,
            'procedimientosByEstado' => $porEstado,
            'procedimientosByExamen' => $porExamen->map(fn ($fila) => [
                'id' => (int) $fila->id,
                'examen' => $fila->examen ?? 'Examen no disponible',
                'count' => (int) $fila->cantidad,
            ]),
            'pendientesByExamen' => $porExamen->filter(fn ($fila) => $fila->pendientes > 0)
                ->sortByDesc('pendientes')->values()->map(fn ($fila) => [
                    'id' => (int) $fila->id,
                    'examen' => $fila->examen ?? 'Examen no disponible',
                    'count' => (int) $fila->pendientes,
                ]),
        ];
    }
}
