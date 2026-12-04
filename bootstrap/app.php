<?php

use App\Http\Middleware\EnsureInstance;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\StartSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Sanctum ya aplica EncryptCookies, StartSession, CSRF y AuthenticateSession
        // en peticiones stateful. No agregues EncryptCookies aquí: desencriptar dos
        // veces invalida la cookie de sesión y el usuario vuelve al login.
        // StartSession se mantiene para los controladores de la API que leen la
        // sesión (p. ej. la sede elegida) en peticiones no stateful.
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
            StartSession::class,
        ]);

        // Aísla cada instancia: una petición dirigida al dominio de otro
        // cliente se rechaza con 503 (ver config/instancias.php).
        $middleware->web(append: [
            EnsureInstance::class,
        ]);

        $middleware->api(append: [
            EnsureInstance::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // La respuesta del MUV puede contener datos sensibles en sus observaciones.
        $exceptions->dontFlash(['respuesta_validacion']);
    })->create();
