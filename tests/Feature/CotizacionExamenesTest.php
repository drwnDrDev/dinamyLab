<?php

use App\Models\Examen;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;

function usuarioParaCotizacion(string $rol): User
{
    return User::factory()->create(['email_verified_at' => now()])->assignRole($rol);
}

it('permite seleccionar exámenes en la lista y generar una cotización imprimible con su total', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create();
    $usuario = usuarioParaCotizacion('agente');

    $primero = Examen::factory()->create(['nombre' => 'Examen cotización A', 'valor' => 45000]);
    $segundo = Examen::factory()->create(['nombre' => 'Examen cotización B', 'valor' => 12000]);

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes'))
        ->assertOk()
        ->assertSee('action="'.route('examenes.cotizacion').'"', false)
        ->assertSee('name="examenes[]"', false)
        ->assertSee('Cotizar seleccionados');

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [$primero->id, $segundo->id]]))
        ->assertOk()
        ->assertSee('Cotización de exámenes')
        ->assertSee('Examen cotización A')
        ->assertSee('Examen cotización B')
        ->assertSee($primero->cup)
        ->assertSee($segundo->cup)
        ->assertSee('$45.000')
        ->assertSee('$12.000')
        ->assertSee('$57.000')
        ->assertSee('window.print()', false);
});

it('valida la selección de exámenes para cotizar', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create();
    $usuario = usuarioParaCotizacion('agente');
    $examen = Examen::factory()->create();

    $this->get(route('examenes.cotizacion', ['examenes' => [$examen->id]]))
        ->assertRedirect(route('login'));

    $sinPermiso = User::factory()->create();
    $this->actingAs($sinPermiso)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [$examen->id]]))
        ->assertForbidden();

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion'))
        ->assertRedirect()
        ->assertSessionHasErrors('examenes');

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [999999]]))
        ->assertSessionHasErrors('examenes.0');

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [$examen->id, $examen->id]]))
        ->assertSessionHasErrors('examenes.0');

    $demasiados = Examen::factory()->count(51)->create()->pluck('id')->all();
    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => $demasiados]))
        ->assertSessionHasErrors('examenes');
});

it('muestra el acceso directo a exámenes en el menú lateral y en el dashboard', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $usuario = usuarioParaCotizacion('admin');

    $this->actingAs($usuario)
        ->get(route('inicio'))
        ->assertOk()
        ->assertSee('aria-label="Ver exámenes"', false)
        ->assertSee('href="'.route('examenes').'"', false)
        ->assertSee('Exámenes');

    $this->actingAs($usuario)
        ->get(route('examenes'))
        ->assertOk()
        ->assertSee('href="'.route('examenes').'"', false);
});

it('muestra el acceso lateral a exámenes únicamente a quien puede verlos', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create();
    $usuario = User::factory()->create();
    $usuario->givePermissionTo('ver_persona');
    \App\Models\Empleado::factory()->create(['user_id' => $usuario->id, 'empresa_id' => $sede->empresa_id])
        ->sedes()->attach($sede->id);

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('inicio'))
        ->assertOk()
        ->assertDontSee('href="'.route('examenes').'"', false);
});
