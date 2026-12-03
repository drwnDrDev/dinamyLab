<?php

namespace App\Services;

use App\Estado;
use App\Models\Parametro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ActualizarDefaultsParametros
{
    public function actualizar(bool $simular = false): array
    {
        $resumen = ['revisados' => 0, 'actualizables' => 0, 'actualizados' => 0];
        $valor = 'TRIM(resultados.resultado)';
        $esMysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        // MySQL usa una colación insensible a mayúsculas; la moda debe contar valores iguales.
        if ($esMysql) {
            $valor = "CAST({$valor} AS BINARY)";
        }

        foreach (Parametro::with('opciones')->lazyById(100) as $parametro) {
            $resumen['revisados']++;
            // La agregación devuelve solo la moda y el total, sin cargar el histórico en PHP.
            $moda = DB::table('resultados')
                ->join('procedimientos', 'procedimientos.id', '=', 'resultados.procedimiento_id')
                ->where('resultados.parametro_id', $parametro->id)
                ->where('procedimientos.examen_id', $parametro->examen_id)
                ->whereNull('procedimientos.deleted_at')
                ->whereIn('procedimientos.estado', [Estado::TERMINADO->value, Estado::ENTREGADO->value])
                ->whereNotNull('resultados.resultado')
                ->whereRaw("TRIM(REPLACE(REPLACE(REPLACE(resultados.resultado, CHAR(9), ''), CHAR(10), ''), CHAR(13), '')) <> ''")
                ->selectRaw("{$valor} AS valor, COUNT(*) AS frecuencia, SUM(COUNT(*)) OVER () AS total")
                ->groupByRaw($valor)
                ->orderByDesc('frecuencia')
                ->orderBy('valor')
                ->first();

            // Comparación entera: exactamente 80 % no alcanza el umbral.
            if (! $moda || (int) $moda->frecuencia * 5 <= (int) $moda->total * 4) {
                continue;
            }
            $nuevo = (string) $moda->valor;
            if ($parametro->default === $nuevo || ! $this->valorValido($parametro, $nuevo)) {
                continue;
            }
            $resumen['actualizables']++;
            if ($simular) {
                continue;
            }

            // Escritura breve y condicional: respeta cambios manuales ocurridos durante el cálculo.
            $actualizacion = Parametro::whereKey($parametro->id)
                ->where('updated_at', $parametro->getRawOriginal('updated_at'))
                ->where('tipo_dato', $parametro->tipo_dato)
                ->where('examen_id', $parametro->examen_id);
            if ($esMysql && $parametro->default !== null) {
                $columna = DB::connection()->getQueryGrammar()->wrap('default');
                $actualizacion->whereRaw("CAST({$columna} AS BINARY) = CAST(? AS BINARY)", [$parametro->default]);
            } else {
                $actualizacion->where('default', $parametro->getRawOriginal('default'));
            }
            $actualizados = $actualizacion->update(['default' => $nuevo]);
            $resumen['actualizados'] += $actualizados;
            if ($actualizados > 0) {
                Log::info('Default de parámetro actualizado por moda.', [
                    'parametro_id' => $parametro->id,
                    'casos' => (int) $moda->total,
                    'frecuencia' => (int) $moda->frecuencia,
                ]);
            }
        }

        return $resumen;
    }

    private function valorValido(Parametro $parametro, string $valor): bool
    {
        $reglas = ['required', 'string', 'max:255'];
        if ($parametro->tipo_dato === 'number') {
            $reglas[] = 'numeric';
            if (! is_numeric($valor) || ! is_finite((float) $valor)) {
                return false;
            }
        } elseif ($parametro->tipo_dato === 'date') {
            $reglas[] = 'date_format:Y-m-d';
        } elseif ($parametro->tipo_dato === 'select') {
            $reglas[] = Rule::in($parametro->opciones->pluck('valor')->map(fn ($opcion) => (string) $opcion)->all());
        }

        return Validator::make(['valor' => $valor], ['valor' => $reglas])->passes();
    }
}
