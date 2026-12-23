<?php

use App\Models\Examen;
use App\Models\IpsExterna;
use App\Models\Remision;
use App\Models\Sede;
use App\Models\User;
use App\Models\ValorRemision;
use Database\Seeders\RolesYPermisosSeeder;

it('muestra los precios de los exámenes y las remisiones que ya tienen precio', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create();
    $usuario = User::factory()->create()->assignRole('agente');

    Examen::factory()->create(['nombre' => 'Examen con precio', 'valor' => 45000]);

    $ips = IpsExterna::create(['nombre' => 'IPS Precio']);
    $conPrecio = Remision::create(['cup' => '900001', 'nombre' => 'Remisión con precio']);
    ValorRemision::create([
        'remision_id' => $conPrecio->id,
        'ips_externa_id' => $ips->id,
        'precio' => 12500,
    ]);
    Remision::create(['cup' => '900002', 'nombre' => 'Remisión sin precio']);

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('examenes'))
        ->assertOk()
        ->assertSee('Examen con precio')
        ->assertSee('$45.000')
        ->assertSee('Remisiones actuales')
        ->assertSee('Remisión con precio')
        ->assertSee('IPS Precio')
        ->assertSee('$12.500')
        ->assertDontSee('Remisión sin precio');
});

it('muestra el precio del examen en la vista de parámetros', function () {
    $this->seed(RolesYPermisosSeeder::class);
    $sede = Sede::factory()->create();
    $usuario = User::factory()->create(['email_verified_at' => now()])->assignRole('admin');

    Examen::factory()->create(['nombre' => 'Examen parámetros', 'valor' => 32000]);

    $this->actingAs($usuario)
        ->withSession(['sede' => $sede])
        ->get(route('parametros.index'))
        ->assertOk()
        ->assertSee('Examen parámetros')
        ->assertSee('$32.000');
});
