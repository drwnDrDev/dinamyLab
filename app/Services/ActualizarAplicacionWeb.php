<?php

namespace App\Services;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ActualizarAplicacionWeb
{
    private const CACHES = ['config:cache', 'route:cache', 'view:cache'];

    public function __construct(private Migrator $migrador) {}

    public function estado(): array
    {
        $bloqueo = $this->abrirBloqueo();
        try {
            $ocupado = ! flock($bloqueo, LOCK_EX | LOCK_NB);
            $estado = $this->leer();
            if (! $ocupado) {
                $estado = $this->reconciliar($estado);
            }

            return $this->presentar($estado, $ocupado);
        } finally {
            fclose($bloqueo);
        }
    }

    public function iniciar(int $usuarioId): array
    {
        return $this->exclusivo(function () use ($usuarioId) {
            $anterior = $this->reconciliar($this->leer());
            if ($this->bloqueado($anterior)) {
                throw new ConflictHttpException('Una migración quedó sin completar. Revise su estado en la base de datos antes de continuar.');
            }
            if ($anterior && collect($anterior['pasos'])->contains(fn ($p) => $p['estado'] !== 'completado')) {
                foreach ($anterior['pasos'] as &$paso) {
                    if ($paso['tipo'] === 'cache' && $paso['estado'] === 'error') {
                        $paso['estado'] = 'pendiente';
                        unset($paso['error']);
                    }
                }
                unset($paso);
                $this->guardar($anterior);

                return $this->presentar($anterior);
            }
            $archivos = $this->archivos();
            $aplicadas = $this->migrador->getRepository()->getRan();
            $pasos = [];
            foreach (array_diff_key($archivos, array_flip($aplicadas)) as $nombre => $archivo) {
                $pasos[] = ['id' => 'migracion:'.$nombre, 'nombre' => $nombre, 'tipo' => 'migracion',
                    'huella' => hash_file('sha256', $archivo), 'estado' => 'pendiente'];
            }
            foreach (self::CACHES as $comando) {
                $pasos[] = ['id' => $comando, 'nombre' => $comando, 'tipo' => 'cache', 'estado' => 'pendiente'];
            }
            $estado = ['id' => (string) Str::uuid(), 'usuario_id' => $usuarioId, 'conexion' => $this->conexion(),
                'inicio' => now()->toIso8601String(), 'pasos' => $pasos];
            $this->guardar($estado);

            return $this->presentar($estado);
        });
    }

    public function avanzar(string $ejecucion, string $pasoId): array
    {
        return $this->exclusivo(function () use ($ejecucion, $pasoId) {
            $estado = $this->reconciliar($this->leer());
            if (! $estado || $estado['id'] !== $ejecucion || $this->bloqueado($estado)) {
                throw new ConflictHttpException('La ejecución cambió o requiere revisión. Actualice el estado antes de continuar.');
            }
            $indice = collect($estado['pasos'])->search(fn ($p) => $p['estado'] !== 'completado');
            if ($indice === false || $estado['pasos'][$indice]['id'] !== $pasoId) {
                throw new ConflictHttpException('Este paso ya se ejecutó o no es el siguiente. Actualice el estado.');
            }
            $paso = &$estado['pasos'][$indice];
            $paso['estado'] = 'ejecutando';
            $paso['inicio'] = now()->toIso8601String();
            unset($paso['error']);
            $this->guardar($estado);
            try {
                if ($paso['tipo'] === 'migracion') {
                    $this->migrar($paso);
                } elseif (in_array($paso['id'], self::CACHES, true)) {
                    if (Artisan::call($paso['id']) !== 0) {
                        throw new RuntimeException('El comando de caché no terminó correctamente.');
                    }
                } else {
                    throw new RuntimeException('Paso no admitido.');
                }
                $paso['estado'] = 'completado';
                $paso['fin'] = now()->toIso8601String();
            } catch (Throwable $exception) {
                $paso['estado'] = 'error';
                $paso['error'] = $paso['tipo'] === 'cache'
                    ? 'No se pudo reconstruir la caché. Revise los permisos de bootstrap/cache y storage/framework/views y el registro del servidor; después puede reanudar este paso.'
                    : $this->mensajeError($exception);
                Log::error('Falló un paso de actualización web.', [
                    'ejecucion' => $estado['id'], 'paso' => $paso['id'],
                    'tipo_error' => class_basename($exception),
                    'codigo_bd' => $exception instanceof QueryException ? ($exception->errorInfo[1] ?? null) : null,
                ]);
            }
            $this->guardar($estado);

            return $this->presentar($estado);
        });
    }

    private function migrar(array $paso): void
    {
        $archivo = $this->archivos()[$paso['nombre']] ?? null;
        if (! $archivo || ! hash_equals($paso['huella'], hash_file('sha256', $archivo))) {
            throw new RuntimeException('El archivo cambió desde el inicio de la actualización.');
        }
        $conexion = DB::connection();
        $limites = null;
        try {
            if (in_array($conexion->getDriverName(), ['mysql', 'mariadb'], true)) {
                $limites = $conexion->selectOne('SELECT @@SESSION.lock_wait_timeout AS ddl, @@SESSION.innodb_lock_wait_timeout AS filas');
                $espera = max(1, (int) config('actualizaciones.espera_bloqueos', 5));
                $conexion->statement('SET SESSION lock_wait_timeout = '.$espera);
                $conexion->statement('SET SESSION innodb_lock_wait_timeout = '.$espera);
            }
            $this->migrador->setOutput(new NullOutput);
            $this->migrador->run([$archivo], ['step' => true]);
            if (! in_array($paso['nombre'], $this->migrador->getRepository()->getRan(), true)) {
                throw new RuntimeException('La migración no quedó registrada.');
            }
        } finally {
            if ($limites) {
                $conexion->statement('SET SESSION lock_wait_timeout = '.(int) $limites->ddl);
                $conexion->statement('SET SESSION innodb_lock_wait_timeout = '.(int) $limites->filas);
            }
        }
    }

    private function reconciliar(?array $estado): ?array
    {
        if (! $estado) {
            return null;
        }
        $aplicadas = null;
        foreach ($estado['pasos'] as &$paso) {
            if (! in_array($paso['estado'], ['error', 'ejecutando', 'interrumpido'], true)) {
                continue;
            }
            if ($paso['tipo'] === 'migracion') {
                $aplicadas ??= $this->migrador->getRepository()->getRan();
                if (in_array($paso['nombre'], $aplicadas, true)) {
                    $paso['estado'] = 'completado';
                    unset($paso['error']);
                    $paso['fin'] = now()->toIso8601String();
                    $this->guardar($estado);
                } elseif ($paso['estado'] === 'ejecutando') {
                    $paso['estado'] = 'interrumpido';
                    $paso['error'] = 'La petición se interrumpió y la migración no quedó registrada. Revise el esquema y el proceso de base de datos desde el panel del hosting antes de continuar.';
                    $this->guardar($estado);
                }
            } elseif ($paso['estado'] === 'ejecutando') {
                $paso['estado'] = 'error';
                $paso['error'] = 'La reconstrucción de caché se interrumpió. Puede reanudar este paso.';
                $this->guardar($estado);
            }
        }

        return $estado;
    }

    private function presentar(?array $estado, bool $ocupado = false): array
    {
        $pasos = $estado['pasos'] ?? [];
        $bloqueado = $this->bloqueado($estado);
        $siguiente = collect($pasos)->first(fn ($p) => $p['estado'] !== 'completado');

        return ['ejecucion' => $estado['id'] ?? null, 'en_ejecucion' => $ocupado,
            'bloqueado' => $bloqueado, 'completado' => $estado !== null && $siguiente === null,
            'siguiente' => $ocupado || $bloqueado ? null : ($siguiente['id'] ?? null),
            'pasos' => array_map(fn ($p) => array_diff_key($p, ['huella' => true]), $pasos)];
    }

    private function bloqueado(?array $estado): bool
    {
        return collect($estado['pasos'] ?? [])->contains(fn ($p) => $p['tipo'] === 'migracion'
            && in_array($p['estado'], ['error', 'interrumpido', 'ejecutando'], true));
    }

    private function archivos(): array
    {
        if (! $this->migrador->repositoryExists()) {
            throw new RuntimeException('No existe el registro de migraciones.');
        }

        return $this->migrador->getMigrationFiles([config('actualizaciones.migraciones', database_path('migrations'))]);
    }

    private function mensajeError(Throwable $exception): string
    {
        $codigo = $exception instanceof QueryException ? (int) ($exception->errorInfo[1] ?? 0) : 0;

        return match ($codigo) {
            1205, 1213 => 'La base de datos no pudo obtener el bloqueo requerido. Revise las sesiones activas y el esquema antes de continuar.',
            1060, 1050 => 'La tabla o columna ya existe. Revise si una ejecución anterior aplicó parte de la migración.',
            1044, 1045, 1142 => 'La conexión no tiene los permisos necesarios. Revise los permisos de base de datos en el hosting.',
            default => 'El paso no pudo completarse. Revise el registro del servidor y el esquema antes de continuar.',
        };
    }

    private function exclusivo(callable $accion): array
    {
        $bloqueo = $this->abrirBloqueo();
        try {
            if (! flock($bloqueo, LOCK_EX | LOCK_NB)) {
                throw new ConflictHttpException('Hay una actualización ejecutándose. Consulte su estado antes de continuar.');
            }

            return $accion();
        } finally {
            fclose($bloqueo);
        }
    }

    private function abrirBloqueo()
    {
        $directorio = $this->directorio();
        if (! is_dir($directorio) && ! mkdir($directorio, 0700, true) && ! is_dir($directorio)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento de actualizaciones.');
        }
        $real = realpath($directorio);
        foreach ([public_path(), storage_path('app/public')] as $publico) {
            $publico = realpath($publico);
            if ($real && $publico && ($real === $publico || str_starts_with($real, $publico.DIRECTORY_SEPARATOR))) {
                throw new RuntimeException('El estado de actualizaciones debe permanecer fuera del directorio público.');
            }
        }
        $bloqueo = fopen($directorio.'/ejecucion.lock', 'c');
        if (! $bloqueo) {
            throw new RuntimeException('No se pudo bloquear la actualización.');
        }

        return $bloqueo;
    }

    private function leer(): ?array
    {
        $ruta = $this->directorio().'/estado.json';

        $estado = is_file($ruta) ? json_decode(file_get_contents($ruta), true, flags: JSON_THROW_ON_ERROR) : null;
        if ($estado && ($estado['conexion'] ?? null) !== $this->conexion()) {
            throw new ConflictHttpException('La configuración de la base de datos cambió. Revise la ejecución anterior antes de actualizar esta conexión.');
        }

        return $estado;
    }

    private function conexion(): string
    {
        $config = DB::connection()->getConfig();

        return hash('sha256', json_encode([config('instancias.actual'), array_intersect_key($config,
            array_flip(['driver', 'host', 'port', 'database', 'unix_socket']))], JSON_THROW_ON_ERROR));
    }

    private function directorio(): string
    {
        return (string) config('actualizaciones.directorio', storage_path('app/private/actualizaciones'));
    }

    private function guardar(array $estado): void
    {
        $ruta = $this->directorio().'/estado.json';
        $temporal = tempnam(dirname($ruta), '.actualizacion-');
        try {
            if ($temporal === false || ! chmod($temporal, 0600)
                || file_put_contents($temporal, json_encode($estado, JSON_THROW_ON_ERROR)) === false
                || ! rename($temporal, $ruta)) {
                throw new RuntimeException('No se pudo guardar el avance de la actualización.');
            }
        } finally {
            if ($temporal && is_file($temporal)) {
                unlink($temporal);
            }
        }
    }
}
