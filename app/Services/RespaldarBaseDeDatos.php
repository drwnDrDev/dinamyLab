<?php

namespace App\Services;

use App\Exceptions\FalloRespaldo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class RespaldarBaseDeDatos
{
    public function ejecutar(): string
    {
        // getConfig() resuelve también DB_URL sin abrir una conexión PDO.
        $connection = DB::connection()->getConfig();

        if (! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new FalloRespaldo('Los respaldos automáticos requieren una conexión MySQL o MariaDB.');
        }

        if (empty($connection['database']) || (int) config('backups.retention_days') < 1 || (int) config('backups.timeout') < 1) {
            throw new FalloRespaldo('Revise la BD, DB_BACKUP_RETENTION_DAYS y DB_BACKUP_TIMEOUT.');
        }

        $binary = $this->clienteDisponible();
        $directory = $this->directorio();
        $prefix = $this->prefijo($connection);
        $lock = fopen($directory.'/'.$prefix.'lock', 'c');

        if ($lock === false) {
            throw new FalloRespaldo('No se pudo abrir el bloqueo del respaldo. Revise los permisos del directorio privado de copias.');
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new FalloRespaldo('Ya hay un respaldo en ejecución para esta base de datos. Espere a que termine antes de intentar otra copia.');
            }

            $path = $this->exportar($directory, $prefix, $connection, $binary);
            // Se depura únicamente después de publicar una copia completa.
            $this->depurar($directory, $prefix, $path);

            return $path;
        } finally {
            fclose($lock);
        }
    }

    public function limitacion(): ?string
    {
        try {
            $this->clienteDisponible();

            return null;
        } catch (FalloRespaldo $exception) {
            return $exception->getMessage();
        }
    }

    protected function permiteProcesos(): bool
    {
        return function_exists('proc_open');
    }

    private function clienteDisponible(): string
    {
        if (! $this->permiteProcesos()) {
            throw new FalloRespaldo('El hosting tiene proc_open deshabilitado. La copia desde la aplicación necesita esa función para ejecutar mysqldump. Obtenga el respaldo desde cPanel o phpMyAdmin, o solicite al proveedor que habilite proc_open para PHP.');
        }
        if (! function_exists('gzopen')) {
            throw new FalloRespaldo('El servidor no permite la compresión gzip de los respaldos. Solicite habilitar zlib en PHP o exporte la base desde cPanel/phpMyAdmin.');
        }
        $binary = (string) config('backups.binary', 'mysqldump');
        foreach ($binary === 'mysqldump' ? ['mysqldump', 'mariadb-dump'] : [$binary] as $nombre) {
            $candidatos = str_contains($nombre, '/') || str_contains($nombre, '\\')
                ? [$nombre]
                : array_map(fn ($directorio) => rtrim($directorio, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$nombre,
                    array_filter(array_merge(explode(PATH_SEPARATOR, getenv('PATH') ?: ''), ['/usr/bin', '/usr/local/bin', '/usr/local/mysql/bin'])));
            foreach ($candidatos as $candidato) {
                if (@is_file($candidato) && @is_executable($candidato)) {
                    return @realpath($candidato) ?: $candidato;
                }
            }
        }

        // open_basedir puede impedir inspeccionar el binario aunque proc_open
        // pueda ejecutarlo. En ese caso se conserva la configuración explícita.
        if ((string) ini_get('open_basedir') !== '') {
            return $binary;
        }

        throw new FalloRespaldo('No se encontró un cliente mysqldump o mariadb-dump ejecutable. Solicite al proveedor la ruta del cliente y configúrela en DB_BACKUP_BINARY, o utilice cPanel/phpMyAdmin para crear la copia.');
    }

    public function listar(): Collection
    {
        $directory = $this->directorio();
        $prefix = $this->prefijo(DB::connection()->getConfig());

        return collect(glob($directory.'/'.$prefix.'*.sql.gz') ?: [])
            ->filter(fn (string $path) => $this->esCopia($path, $directory, $prefix))
            ->map(fn (string $path) => [
                'nombre' => basename($path),
                'bytes' => filesize($path),
                'fecha' => filemtime($path),
            ])
            ->sortByDesc('nombre')->values();
    }

    public function ruta(string $nombre): ?string
    {
        if (basename($nombre) !== $nombre || str_contains($nombre, '\\')) {
            return null;
        }

        $directory = $this->directorio();
        $prefix = $this->prefijo(DB::connection()->getConfig());
        $path = $directory.'/'.$nombre;

        return $this->esCopia($path, $directory, $prefix) ? $path : null;
    }

    public function eliminar(string $nombre): bool
    {
        $path = $this->ruta($nombre);

        if ($path === null) {
            return false;
        }

        if (! unlink($path)) {
            throw new FalloRespaldo('No se pudo eliminar la copia de seguridad.');
        }

        return true;
    }

    private function prefijo(array $connection): string
    {
        $identity = implode('|', [config('instancias.actual'), $connection['host'] ?? '', $connection['port'] ?? '', $connection['unix_socket'] ?? '', $connection['database'] ?? '']);

        return 'db-'.(Str::slug(config('instancias.actual') ?: 'local') ?: 'instancia').'-'.substr(hash('sha256', $identity), 0, 12).'-';
    }

    private function esCopia(string $path, string $directory, string $prefix): bool
    {
        // Solo archivos completos de esta instancia/conexión, sin enlaces ni rutas externas.
        return preg_match('/\A'.preg_quote($prefix, '/').'\d{8}_\d{6}_\d{6}-[a-f0-9]{8}\.sql\.gz\z/', basename($path)) === 1
            && ! is_link($path)
            && is_file($path)
            && is_readable($path)
            && realpath($path) === $directory.DIRECTORY_SEPARATOR.basename($path);
    }

    private function directorio(): string
    {
        $directory = (string) config('backups.path');

        if ($directory === '') {
            throw new FalloRespaldo('DB_BACKUP_PATH no puede estar vacío.');
        }

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new FalloRespaldo('No se pudo crear el directorio de respaldos. Revise sus permisos en el hosting.');
        }

        $directory = realpath($directory);

        foreach ([public_path(), storage_path('app/public')] as $public) {
            $public = realpath($public);

            if ($public !== false && ($directory === $public || str_starts_with($directory, $public.DIRECTORY_SEPARATOR))) {
                throw new FalloRespaldo('DB_BACKUP_PATH debe estar fuera de los directorios públicos.');
            }
        }

        if ($directory === false || ! is_writable($directory)) {
            throw new FalloRespaldo('El directorio de respaldos no tiene permisos de escritura.');
        }

        return $directory;
    }

    private function exportar(string $directory, string $prefix, array $connection, string $binary): string
    {
        $path = $directory.'/'.$prefix.now()->format('Ymd_His_u').'-'.bin2hex(random_bytes(4)).'.sql.gz';
        $partial = $path.'.part';
        $credentials = null;
        $gzip = null;
        $process = null;
        $previousMask = umask(0077);

        try {
            $credentials = tempnam($directory, '.mysql-');

            if ($credentials === false) {
                throw new FalloRespaldo('No se pudo crear el archivo temporal de conexión. Revise el espacio disponible y los permisos del directorio privado.');
            }

            $options = [
                'user' => $connection['username'],
                'password' => $connection['password'],
                'host' => $connection['host'],
                'port' => $connection['port'],
                'default-character-set' => $connection['charset'] ?? 'utf8mb4',
            ];

            if (! empty($connection['unix_socket'])) {
                $options['socket'] = $connection['unix_socket'];
            } else {
                $options['protocol'] = 'TCP';
            }

            if (defined('PDO::MYSQL_ATTR_SSL_CA') && ! empty($connection['options'][constant('PDO::MYSQL_ATTR_SSL_CA')])) {
                $options['ssl-ca'] = $connection['options'][constant('PDO::MYSQL_ATTR_SSL_CA')];
                $options['ssl-mode'] = 'VERIFY_CA';
            }

            $contents = "[client]\n";

            foreach ($options as $key => $value) {
                $value = strtr((string) $value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']);
                $contents .= $key.'="'.$value.'"'."\n";
            }

            if (file_put_contents($credentials, $contents) !== strlen($contents)) {
                throw new FalloRespaldo('No se pudo escribir el archivo temporal de conexión. Revise el espacio disponible y los permisos del directorio privado.');
            }

            $gzip = gzopen($partial, 'wb6');

            if ($gzip === false) {
                throw new FalloRespaldo('No se pudo abrir el archivo de respaldo. Revise el espacio disponible y los permisos del directorio privado.');
            }

            // Sin shell ni contraseñas en los argumentos; salida comprimida por bloques.
            $arguments = [
                $binary,
                '--defaults-file='.$credentials,
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--no-tablespaces',
            ];
            if (! str_contains(strtolower(basename($binary)), 'mariadb')) {
                $arguments[] = '--set-gtid-purged=OFF';
            }
            array_push($arguments, '--hex-blob', '--', $connection['database']);
            $process = new Process($arguments, timeout: (int) config('backups.timeout'));
            $process->disableOutput();
            $bytes = 0;
            $exitCode = $process->run(function (string $type, string $buffer) use ($gzip, &$bytes): void {
                if ($type !== Process::OUT) {
                    return;
                }

                $length = strlen($buffer);

                if (gzwrite($gzip, $buffer) !== $length) {
                    throw new FalloRespaldo('No se pudo escribir el respaldo completo; revise el espacio disponible.');
                }

                $bytes += $length;
            });

            if ($exitCode !== 0 || $bytes === 0) {
                throw new FalloRespaldo("mysqldump falló (código {$exitCode}) o no produjo datos. Revise el cliente MySQL, la conexión y los permisos de BD, o genere la copia desde cPanel/phpMyAdmin.");
            }

            $closed = gzclose($gzip);
            $gzip = null;

            if (! $closed || ! rename($partial, $path)) {
                throw new FalloRespaldo('No se pudo finalizar el archivo de respaldo. Revise el espacio disponible y los permisos del directorio privado.');
            }

            return $path;
        } finally {
            if ($process?->isRunning()) {
                $process->stop();
            }

            if (is_resource($gzip)) {
                gzclose($gzip);
            }

            if (is_string($credentials) && is_file($credentials)) {
                unlink($credentials);
            }

            if (is_file($partial)) {
                unlink($partial);
            }

            umask($previousMask);
        }
    }

    private function depurar(string $directory, string $prefix, string $current): void
    {
        $cutoff = now()->subDays((int) config('backups.retention_days'))->getTimestamp();

        foreach (glob($directory.'/'.$prefix.'*.sql.gz') ?: [] as $path) {
            if ($path !== $current && ! is_link($path) && is_file($path) && filemtime($path) < $cutoff && ! unlink($path)) {
                throw new FalloRespaldo('El respaldo se creó, pero no se pudo depurar una copia vencida.');
            }
        }
    }
}
