<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EstadoDespliegueController extends Controller
{
    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return to_route('actualizaciones.index');
        }

        return response()->json([
            'estado' => 'web_disponible',
            'mensaje' => 'La aplicación atiende peticiones web. Puede aplicar actualizaciones desde Administración → Actualizaciones.',
            'comprobaciones' => [
                'configuracion_cacheada' => app()->configurationIsCached(),
                'rutas_cacheadas' => app()->routesAreCached(),
                'manifest_frontend_disponible' => is_file(public_path('build/manifest.json')),
            ],
            'alcance' => 'No se comprueba el estado de la base de datos ni de sus migraciones.',
        ])->header('Cache-Control', 'no-store');
    }
}
