<?php

namespace App\Http\Controllers;

use App\Services\ActualizarAplicacionWeb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ActualizacionWebController extends Controller
{
    public function index(): Response
    {
        return response()->view('admin.actualizaciones.index')->header('Cache-Control', 'private, no-store');
    }

    public function estado(ActualizarAplicacionWeb $actualizador): JsonResponse
    {
        return $this->responder(fn () => $actualizador->estado());
    }

    public function iniciar(Request $request, ActualizarAplicacionWeb $actualizador): JsonResponse
    {
        return $this->responder(fn () => $actualizador->iniciar($request->user()->id));
    }

    public function avanzar(Request $request, ActualizarAplicacionWeb $actualizador): JsonResponse
    {
        $datos = $request->validate([
            'ejecucion' => ['required', 'uuid'], 'paso' => ['required', 'string', 'max:180'],
        ]);

        return $this->responder(fn () => $actualizador->avanzar($datos['ejecucion'], $datos['paso']));
    }

    private function responder(callable $accion): JsonResponse
    {
        try {
            $respuesta = response()->json($accion());
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('No se pudo acceder al actualizador web.', ['tipo_error' => class_basename($exception)]);
            $respuesta = response()->json(['message' => 'No se pudo consultar la actualización. Revise la conexión de base de datos, los permisos de storage y el registro del servidor.'], 503);
        }

        return $respuesta->header('Cache-Control', 'private, no-store');
    }
}
