<?php

use App\Models\Empleado;
use App\Models\Resolucion;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->sede = Sede::factory()->create();
});

test('el administrador puede crear consultar editar y eliminar resoluciones', function () {
    $this->actingAs($this->admin)
        ->get(route('resoluciones.index'))
        ->assertOk()
        ->assertSee('Aún no hay resoluciones registradas.');

    $this->get(route('resoluciones.create'))->assertOk()->assertSee('Número de resolución DIAN');

    $this->post(route('resoluciones.store'), [
        'sede_id' => $this->sede->id,
        'prefijo' => 'ABC',
        'res_facturacion' => 'RES-2026-10',
        'incio_facturacion' => 100,
        'fin_facturacion' => 999,
        'fecha_inicio' => '2026-01-01',
        'fecha_fin' => '2026-12-31',
        'activa' => 1,
    ])->assertRedirect(route('resoluciones.index'))
        ->assertSessionHas('success');

    $resolucion = Resolucion::sole();
    expect($resolucion->uso)->toBeInstanceOf(Sede::class)
        ->and($resolucion->uso_id)->toBe($this->sede->id)
        ->and($resolucion->activa)->toBeTrue();

    $this->get(route('resoluciones.index'))
        ->assertOk()
        ->assertSee('RES-2026-10')
        ->assertSee($this->sede->nombre);
    $this->get(route('resoluciones.show', $resolucion))
        ->assertOk()
        ->assertSee('100 – 999');
    $this->get(route('resoluciones.edit', $resolucion))
        ->assertOk()
        ->assertSee('value="RES-2026-10"', false);

    $otraSede = Sede::factory()->create();
    $this->put(route('resoluciones.update', $resolucion), [
        'sede_id' => $otraSede->id,
        'prefijo' => 'DEF',
        'res_facturacion' => 'RES-2026-11',
        'incio_facturacion' => 200,
        'fin_facturacion' => 1200,
        'fecha_inicio' => '2026-02-01',
        'fecha_fin' => '2027-01-31',
        'activa' => 0,
    ])->assertRedirect(route('resoluciones.show', $resolucion))
        ->assertSessionHas('success');

    $resolucion->refresh();
    expect($resolucion->uso_id)->toBe($otraSede->id)
        ->and($resolucion->prefijo)->toBe('DEF')
        ->and($resolucion->activa)->toBeFalse();

    $empleado = Empleado::factory()->create(['empresa_id' => $otraSede->empresa_id]);
    DB::table('facturas')->insert([
        'tipo' => 'FACTURA',
        'numero' => 987654321,
        'fecha_emision' => now(),
        'sede_id' => $otraSede->id,
        'empleado_id' => $empleado->id,
        'resolucion_id' => $resolucion->id,
        'pagador_type' => Sede::class,
        'pagador_id' => $otraSede->id,
        'subtotal' => 100,
        'total' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->delete(route('resoluciones.destroy', $resolucion))
        ->assertRedirect(route('resoluciones.show', $resolucion))
        ->assertSessionHas('error', 'No se puede eliminar una resolución que ya tiene facturas asociadas.');
    $this->assertDatabaseHas('resoluciones', ['id' => $resolucion->id]);
    DB::table('facturas')->where('resolucion_id', $resolucion->id)->delete();

    $this->delete(route('resoluciones.destroy', $resolucion))
        ->assertRedirect(route('resoluciones.index'))
        ->assertSessionHas('success');
    $this->assertDatabaseMissing('resoluciones', ['id' => $resolucion->id]);
});

test('solo administradores pueden acceder al crud de resoluciones', function () {
    Role::findOrCreate('prestador', 'web');
    $prestador = User::factory()->create();
    $prestador->assignRole('prestador');

    $this->actingAs($prestador)
        ->get(route('resoluciones.index'))
        ->assertForbidden();
    $this->post(route('resoluciones.store'), [])
        ->assertForbidden();
});

test('valida el rango y vigencia antes de crear la resolución', function () {
    $this->actingAs($this->admin)
        ->from(route('resoluciones.create'))
        ->post(route('resoluciones.store'), [
            'sede_id' => $this->sede->id,
            'incio_facturacion' => 500,
            'fin_facturacion' => 100,
            'fecha_inicio' => '2026-12-31',
            'fecha_fin' => '2026-01-01',
            'activa' => 1,
        ])
        ->assertRedirect(route('resoluciones.create'))
        ->assertSessionHasErrors(['fin_facturacion', 'fecha_fin']);

    $this->assertDatabaseCount('resoluciones', 0);
});
