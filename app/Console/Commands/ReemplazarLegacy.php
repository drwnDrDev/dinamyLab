<?php

namespace App\Console\Commands;

use App\Services\Legacy\ReemplazarOperaciones;
use App\Services\RespaldarBaseDeDatos;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class ReemplazarLegacy extends Command
{
    protected $signature = 'legacy:reemplazar {plan : Archivo normalizado.json revisado} {--confirmar= : SHA-256 exacto del archivo que se autoriza a importar}';

    protected $description = 'Reemplaza únicamente operaciones, con respaldo previo y comprobación de catálogos';

    public function handle(ReemplazarOperaciones $importador, RespaldarBaseDeDatos $backups): int
    {
        try {
            $path = realpath((string) $this->argument('plan'));
            $root = realpath(storage_path('app/private/legacy'));
            if (! $path || ! $root || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Se requiere un plan dentro del almacenamiento privado de legado.');
            }
            if (! hash_equals(hash_file('sha256', $path), (string) $this->option('confirmar'))) {
                $this->error('Falta confirmar el SHA-256 exacto del archivo revisado.');

                return self::FAILURE;
            }
            if (! app()->isDownForMaintenance()) {
                $this->error('Active mantenimiento y detenga queue y scheduler antes del reemplazo.');

                return self::FAILURE;
            }
            $plan = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            if (($plan['apto_para_importar'] ?? false) !== true) {
                throw new RuntimeException('El plan todavía contiene bloqueos.');
            }
            $backup = $backups->ejecutar();
            $this->info('Respaldo previo creado: '.basename($backup));
            $resumen = $importador->aplicar($plan);
            $this->table(['Tabla', 'Filas finales'], collect($resumen['conteos'])->map(fn ($n, $t) => [$t, $n])->values()->all());
            $this->info('Reemplazo completado. Catálogos y configuración verificados sin cambios.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // No publicar excepciones SQL que pudieran contener datos personales.
            $this->error('No se completó el reemplazo. Los cambios de la transacción se revierten. Tipo: '.class_basename($exception));

            return self::FAILURE;
        }
    }
}
