<?php

namespace App\Http\Controllers;

use App\Services\ActualizarAplicacionWeb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ActualizacionWebController extends Controller
{
    public function index(Request $request, ActualizarAplicacionWeb $actualizador): Response|JsonResponse
    {
        if ($request->expectsJson()) {
            return $this->estado($actualizador);
        }
        $estadoActual = null;
        $errorActual = null;
        try {
            $estadoActual = $actualizador->estado();
        } catch (Throwable $exception) {
            $errorActual = $exception instanceof HttpExceptionInterface ? $exception->getMessage() : $this->registrarError($exception);
        }

        return response()->view('admin.actualizaciones.index', compact('estadoActual', 'errorActual'))
            ->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
    }

    public function estado(ActualizarAplicacionWeb $actualizador): JsonResponse
    {
        return $this->responder(fn () => $actualizador->estado());
    }

    public function iniciar(Request $request, ActualizarAplicacionWeb $actualizador): JsonResponse|RedirectResponse
    {
        return $this->responder(fn () => $actualizador->iniciar($request->user()->id), true);
    }

    public function avanzar(Request $request, ActualizarAplicacionWeb $actualizador): JsonResponse|RedirectResponse
    {
        $datos = $request->validate([
            'ejecucion' => ['required', 'uuid'], 'paso' => ['required', 'string', 'max:180'],
        ]);

        return $this->responder(fn () => $actualizador->avanzar($datos['ejecucion'], $datos['paso']), true);
    }

    private function responder(callable $accion, bool $formulario = false): JsonResponse|RedirectResponse
    {
        $volver = $formulario && ! request()->expectsJson();
        try {
            $estado = $accion();
        } catch (HttpExceptionInterface $exception) {
            if ($volver) {
                return to_route('actualizaciones.index')->with('error', $exception->getMessage());
            }
            throw $exception;
        } catch (Throwable $exception) {
            $mensaje = $this->registrarError($exception);
            if ($volver) {
                return to_route('actualizaciones.index')->with('error', $mensaje);
            }

            return response()->json(['message' => $mensaje], 503)->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
        }

        return $volver ? to_route('actualizaciones.index')
            : response()->json($estado)->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
    }

    private function registrarError(Throwable $exception): string
    {
        Log::error('No se pudo acceder al actualizador web.', ['tipo_error' => class_basename($exception)]);

        return 'No se pudo consultar la actualización. Revise la conexión de base de datos, los permisos de storage y el registro del servidor.';
    }
}
