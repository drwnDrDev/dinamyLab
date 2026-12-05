<?php

namespace App\Http\Controllers;

use App\Exceptions\FalloRespaldo;
use App\Services\RegistrarActividad;
use App\Services\RespaldarBaseDeDatos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupController extends Controller
{
    public function index(Request $request, RespaldarBaseDeDatos $backups): Response
    {
        $error = null;

        try {
            $copias = $backups->listar();
        } catch (Throwable $exception) {
            $this->registrarError('listar', $exception);
            $copias = collect();
            $error = 'No se pudieron consultar las copias. Revise la configuración y los permisos del directorio de respaldos.';
        }

        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator($copias->forPage($page, 20)->values(), $copias->count(), 20, $page, [
            'path' => route('backups.index'),
        ]);

        return response()->view('admin.backups.index', [
            'backups' => $paginator,
            'cantidad' => $copias->count(),
            'bytes' => $copias->sum('bytes'),
            'ultima' => $copias->first(),
            'zona' => config('backups.timezone'),
            'error' => $error,
            'limitacion' => $backups->limitacion(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(RespaldarBaseDeDatos $backups): RedirectResponse
    {
        try {
            $path = $backups->ejecutar();
        } catch (Throwable $exception) {
            $this->registrarError('crear', $exception);

            $motivo = $exception instanceof FalloRespaldo ? $exception->getMessage()
                : 'El servidor no pudo completar el respaldo. Revise el registro o genere una copia desde cPanel/phpMyAdmin.';

            return to_route('backups.index')->with('error', 'No se pudo crear la copia. '.$motivo);
        }

        RegistrarActividad::registrar('backup.creado', detalles: ['archivo' => basename($path)], usarContextoSesion: false);

        return to_route('backups.index')->with('success', 'Copia de seguridad creada correctamente.');
    }

    public function download(string $backup, RespaldarBaseDeDatos $backups): BinaryFileResponse
    {
        try {
            $path = $backups->ruta($backup);
        } catch (Throwable $exception) {
            $this->registrarError('descargar', $exception);
            abort(503, 'No se pudo acceder al almacenamiento de respaldos.');
        }

        abort_if($path === null, 404);

        RegistrarActividad::registrar('backup.descargado', detalles: ['archivo' => $backup], usarContextoSesion: false);

        return response()->download($path, $backup, [
            'Content-Type' => 'application/gzip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    public function destroy(string $backup, RespaldarBaseDeDatos $backups): RedirectResponse
    {
        try {
            $deleted = $backups->eliminar($backup);
        } catch (Throwable $exception) {
            $this->registrarError('eliminar', $exception);

            return to_route('backups.index')->with('error', 'No se pudo eliminar la copia. Revise los permisos del directorio de respaldos.');
        }

        abort_unless($deleted, 404);

        RegistrarActividad::registrar('backup.eliminado', detalles: ['archivo' => $backup], usarContextoSesion: false);

        return to_route('backups.index')->with('success', 'Copia de seguridad eliminada correctamente.');
    }

    private function registrarError(string $accion, Throwable $exception): void
    {
        Log::error('Falló la administración de respaldos.', [
            'accion' => $accion,
            'instance' => config('instancias.actual'),
            'reason' => $exception->getMessage(),
        ]);
    }
}
