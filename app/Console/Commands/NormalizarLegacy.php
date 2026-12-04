<?php

namespace App\Console\Commands;

use App\Services\Legacy\EstadoDestino;
use App\Services\Legacy\LeerVolcadoSql;
use App\Services\Legacy\NormalizarOperaciones;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class NormalizarLegacy extends Command
{
    protected $signature = 'legacy:normalizar {archivo : Ruta del volcado SQL antiguo} {--mapa= : Archivo JSON de equivalencias revisadas} {--sede=1 : Sede actual de destino para la simulación}';

    protected $description = 'Prepara archivos privados de operaciones normalizadas sin modificar la base de datos';

    public function handle(LeerVolcadoSql $lector, NormalizarOperaciones $normalizador): int
    {
        try {
            $archivo = (string) $this->argument('archivo');
            if (! is_file($archivo) || ! is_readable($archivo)) {
                throw new RuntimeException('El archivo SQL no existe o no se puede leer.');
            }
            $mapa = [];
            if ($this->option('mapa')) {
                $mapa = json_decode(file_get_contents((string) $this->option('mapa')), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($mapa)) {
                    throw new RuntimeException('El mapa debe ser un objeto JSON.');
                }
            }
            $mapa['sede_id'] ??= (int) $this->option('sede');
            $sourceHash = hash_file('sha256', $archivo);
            $estado = new EstadoDestino;
            $antes = $estado->capturar();
            $origen = $lector->leer($archivo);
            $plan = $normalizador->preparar($origen, $mapa);
            if ($antes !== $estado->capturar()) {
                throw new RuntimeException('La base de destino cambió durante la simulación. Repita cuando no haya actividad.');
            }
            $directory = $this->directorio(Str::slug(pathinfo($archivo, PATHINFO_FILENAME)).'-'.substr($sourceHash, 0, 12));
            $meta = ['fuente_sha256' => $sourceHash, 'generado_en' => now()->toIso8601String(), 'sede_id' => $mapa['sede_id']];
            $this->guardar($directory.'/reporte.json', [...$meta, ...array_diff_key($plan, array_flip(['tablas', 'legado', 'equivalencias', 'pendientes'])), 'pendientes_por_tabla' => array_map('count', $plan['pendientes']), 'destino_antes' => $antes]);
            $this->guardar($directory.'/normalizado.json', [...$meta, 'version' => 1, 'apto_para_importar' => $plan['apto_para_importar'], 'destino_antes' => $antes, 'equivalencias' => $plan['equivalencias'], 'tablas' => $plan['tablas']]);
            $this->guardar($directory.'/legado_operativo.json', [...$meta, 'tablas' => $plan['legado']]);
            $this->guardar($directory.'/pendientes.json', [...$meta, 'incidencias' => $plan['incidencias'], 'tablas' => $plan['pendientes']]);
            if (! file_exists($directory.'/mapa.ejemplo.json')) {
                $this->guardar($directory.'/mapa.ejemplo.json', [
                    'sede_id' => $mapa['sede_id'], 'usuario_id' => null,
                    'examenes' => $plan['equivalencias']['examenes'],
                    'tipos_documento' => ['PS' => null, 'PT' => null],
                    'fusionar_personas' => new \stdClass, 'personas' => new \stdClass,
                    'prestadores' => array_fill_keys(array_keys($origen['prestadors']), null),
                    'procedimientos' => new \stdClass, 'parametros' => new \stdClass,
                    'pais_extranjeros' => null,
                    'campos_operativos' => ['diagnostico_principal' => null, 'codigo_finalidad' => null,
                        'codigo_modalidad' => null, 'codigo_via_ingreso' => null, 'codigo_servicio' => null],
                ]);
            }
            $this->info('Simulación completada. La base de datos actual no se modificó.');
            $this->table(['Tabla de destino', 'Filas propuestas'], collect($plan['resumen']['normalizado'])->map(fn ($count, $table) => [$table, $count])->values()->all());
            $this->line('Archivos privados: '.$directory);
            $this->line('Incidencias: '.count($plan['incidencias']).'. Consulte reporte.json antes de preparar el reemplazo.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // No mostrar datos personales, SQL ni consultas que puedan contener resultados.
            $this->error('No se pudo preparar el legado. Revise que el SQL y el mapa tengan el formato documentado. Tipo: '.class_basename($exception));

            return self::FAILURE;
        }
    }

    private function directorio(string $nombre): string
    {
        $root = storage_path('app/private');
        if (! is_dir($root) || is_link($root)) {
            throw new RuntimeException('Se requiere un directorio privado de almacenamiento.');
        }
        $directory = $root.'/legacy/'.$nombre;
        $mask = umask(0077);
        try {
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new RuntimeException('No se pudo crear el directorio privado.');
            }
            $resolved = realpath($directory);
            if (! $resolved || ! str_starts_with($resolved, realpath($root).DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('El destino debe estar dentro del almacenamiento privado.');
            }
            foreach ([public_path(), storage_path('app/public')] as $public) {
                $public = realpath($public);
                if ($public && ($resolved === $public || str_starts_with($resolved, $public.DIRECTORY_SEPARATOR))) {
                    throw new RuntimeException('El destino no puede estar dentro de un directorio público.');
                }
            }
            chmod($resolved, 0700);

            return $resolved;
        } finally {
            umask($mask);
        }
    }

    private function guardar(string $path, array $data): void
    {
        $mask = umask(0077);
        $temporary = null;
        try {
            $temporary = tempnam(dirname($path), '.legacy-');
            if ($temporary === false) {
                throw new RuntimeException('No se pudo crear un archivo privado.');
            }
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (file_put_contents($temporary, $json) !== strlen($json) || ! rename($temporary, $path)) {
                throw new RuntimeException('No se pudo publicar el archivo privado.');
            }
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
            umask($mask);
        }
    }
}
