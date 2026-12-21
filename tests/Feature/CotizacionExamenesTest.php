<?php

use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Municipio;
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
        ->assertSee('id="cotizacion-examenes-root"', false)
        ->assertSee('id="cotizacion-examenes-data"', false)
        ->assertSee('window.print()', false);

    $respuesta = $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [$primero->id, $segundo->id]]));

    expect($respuesta->viewData('examenesIniciales'))->toBe([
        ['id' => $primero->id, 'cup' => $primero->cup, 'nombre' => 'Examen cotización A', 'valor' => 45000.0, 'cantidad' => 1],
        ['id' => $segundo->id, 'cup' => $segundo->cup, 'nombre' => 'Examen cotización B', 'valor' => 12000.0, 'cantidad' => 1],
    ]);
});

it('incluye los datos de contacto de la sede y un código QR en la cotización', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create(['nombre' => 'Sede Norte']);
    $usuario = usuarioParaCotizacion('agente');
    $examen = Examen::factory()->create();

    $municipio = Municipio::create([
        'departamento' => 'Valle del Cauca',
        'codigo_departamento' => '76',
        'municipio' => 'Cali',
        'codigo_municipio' => '76892',
    ]);
    $sede->telefonos()->create(['numero' => '3001234567']);
    $sede->direccion()->create([
        'direccion' => 'Calle 10 # 20-30',
        'municipio_id' => $municipio->id,
    ]);

    $respuesta = $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes.cotizacion', ['examenes' => [$examen->id]]));

    $respuesta->assertOk()
        ->assertSee('Sede Norte')
        ->assertSee('3001234567')
        ->assertSee('Calle 10 # 20-30')
        ->assertSee('Cali')
        ->assertSee('data-qr-contacto="sede"', false)
        ->assertSee('data:image/svg+xml;base64,', false);

    $sedeCotizacion = $respuesta->viewData('sedeCotizacion');

    expect($sedeCotizacion['nombre'])->toBe('Sede Norte')
        ->and($sedeCotizacion['telefonos'])->toBe(['3001234567'])
        ->and($sedeCotizacion['direccion'])->toContain('Calle 10 # 20-30')
        ->and($sedeCotizacion['direccion'])->toContain('Cali')
        ->and($sedeCotizacion['contenido_qr'])->toContain('TEL;TYPE=WORK,VOICE:3001234567')
        ->and($sedeCotizacion['qr'])->toStartWith('data:image/svg+xml;base64,');
    expect(base64_decode(substr($sedeCotizacion['qr'], strlen('data:image/svg+xml;base64,'))))->toContain('<svg');
});

it('permite consultar y registrar remisiones a quien puede ver exámenes', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $usuario = User::factory()->create();
    $usuario->givePermissionTo('ver_examen');

    $this->actingAs($usuario, 'sanctum')
        ->getJson('/api/remisiones')
        ->assertOk();

    $this->actingAs($usuario, 'sanctum')
        ->postJson('/api/remisiones', [
            'cup' => '009999',
            'nombre' => 'Remisión desde cotización',
            'valor' => 18000,
            'destino' => 'IPS cotización',
        ])
        ->assertCreated()
        ->assertJsonPath('seleccion.valor', '18000.00');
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
    Empleado::factory()->create(['user_id' => $usuario->id, 'empresa_id' => $sede->empresa_id])
        ->sedes()->attach($sede->id);

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('inicio'))
        ->assertOk()
        ->assertDontSee('href="'.route('examenes').'"', false);
});
