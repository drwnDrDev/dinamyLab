<?php

namespace App\Console\Commands;

use App\Services\ActualizarDefaultsParametros as Actualizador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ActualizarDefaultsParametros extends Command
{
    protected $signature = 'parametros:actualizar-defaults {--dry-run : Calcula los candidatos sin modificar parámetros}';

    protected $description = 'Actualiza el default de cada parámetro si la moda supera el 80 % de sus resultados';

    public function handle(Actualizador $actualizador): int
    {
        $bloqueo = Cache::lock('parametros:actualizar-defaults', 7200);
        if (! $bloqueo->get()) {
            $this->info('Ya hay una actualización de defaults en ejecución.');

            return self::SUCCESS;
        }

        try {
            $simular = (bool) $this->option('dry-run');
            $resumen = $actualizador->actualizar($simular);
            Log::info('Actualización periódica de defaults de parámetros completada.', [
                ...$resumen, 'simulacion' => $simular,
            ]);
            $this->info("Parámetros revisados: {$resumen['revisados']}. Candidatos: {$resumen['actualizables']}. Actualizados: {$resumen['actualizados']}.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // No incluir valores clínicos ni consultas SQL en los logs del mantenimiento.
            Log::error('Falló la actualización de defaults de parámetros.', ['tipo_error' => $exception::class]);
            $this->error('No se pudo completar la actualización de defaults. Consulte el registro de mantenimiento.');

            return self::FAILURE;
        } finally {
            $bloqueo->release();
        }
    }
}
