<?php

use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->seed(RolesYPermisosSeeder::class);
    config(['instancias.actual' => null, 'instancias.hosts' => []]);
});

test('el diagnostico de despliegue exige iniciar sesion', function () {
    Artisan::shouldReceive('call')->never();

    $this->get('/peploy-test')->assertRedirect(route('login'));
});

test('el diagnostico de despliegue esta reservado a administracion', function () {
    $usuario = User::factory()->create();
    $usuario->assignRole('prestador');
    Artisan::shouldReceive('call')->never();

    $this->actingAs($usuario)->getJson('/peploy-test')->assertForbidden();
});

test('el administrador obtiene un diagnostico sin ejecutar artisan ni limpiar caches', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Cache::put('prueba-despliegue', 'conservar', 60);
    Artisan::shouldReceive('call')->never();

    foreach (range(1, 2) as $intento) {
        $this->actingAs($admin)->getJson(route('deploy-test'))
            ->assertOk()
            ->assertJsonPath('estado', 'web_disponible')
            ->assertJsonStructure(['mensaje', 'alcance', 'comprobaciones' => [
                'configuracion_cacheada', 'rutas_cacheadas', 'manifest_frontend_disponible',
            ]])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    expect(Cache::get('prueba-despliegue'))->toBe('conservar');
    expect(User::count())->toBe(1);
});
