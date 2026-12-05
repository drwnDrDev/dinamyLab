<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class EstadoDespliegueController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'estado' => 'web_disponible',
            'mensaje' => 'La aplicación atiende peticiones web. Las migraciones se ejecutan desde la terminal del servidor.',
            'comprobaciones' => [
                'configuracion_cacheada' => app()->configurationIsCached(),
                'rutas_cacheadas' => app()->routesAreCached(),
                'manifest_frontend_disponible' => is_file(public_path('build/manifest.json')),
            ],
            'alcance' => 'No se comprueba el estado de la base de datos ni de sus migraciones.',
        ])->header('Cache-Control', 'no-store');
    }
}
