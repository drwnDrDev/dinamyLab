<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Persona;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DescuentoOrdenTest extends TestCase
{
    use RefreshDatabase;

    private Examen $examen;

    private Persona $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
        $sede = Sede::factory()->create();
        $usuario = User::factory()->create();
        $usuario->assignRole('prestador');
        Empleado::factory()->create(['user_id' => $usuario->id, 'empresa_id' => $sede->empresa_id])
            ->sedes()->attach($sede->id);
        $this->paciente = Persona::factory()->create();
        $this->examen = Examen::factory()->create(['valor' => 20000]);
        $this->actingAs($usuario)->withSession(['sede' => $sede]);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'paciente_id' => $this->paciente->id, 'numero_orden' => 'DESCUENTO-1',
            'fecha_orden' => now()->format('Y-m-d'), 'modalidad' => '01', 'finalidad' => '15', 'via_ingreso' => '01',
            'examenes' => [['id' => $this->examen->id, 'cantidad' => 2, 'valor' => 1]],
            'remisiones' => [['cup' => '903895', 'nombre' => 'Prueba externa', 'valor' => 30000, 'destino' => 'IPS externa']],
            'descuento' => 10000, 'abono' => 20000, 'total' => 1,
        ], $cambios);
    }

    public function test_persiste_descuento_y_calcula_total_desde_precios_del_servidor(): void
    {
        $respuesta = $this->postJson('/api/ordenes', $this->datos())->assertCreated()
            ->assertJsonPath('data.total', '70000.00')
            ->assertJsonPath('data.descuento', '10000.00')
            ->assertJsonPath('data.total_pagar', '60000.00');
        $orden = Orden::findOrFail($respuesta->json('data.id'));
        $this->assertSame('10000.00', $orden->descuento);
        $this->assertSame('20000.00', $orden->abono);
        $this->assertSame('60000.00', $orden->total_pagar);
        $this->getJson('/api/orden/'.$orden->id)->assertOk()->assertJsonPath('descuento', '10000.00')->assertJsonPath('total_pagar', '60000.00');
        $this->get(route('ordenes.show', $orden))->assertOk()
            ->assertSeeInOrder(['Subtotal', '$70.000', 'Descuento', '$10.000', 'Total', '$60.000', 'Abonado', '$20.000', 'Saldo pendiente', '$40.000']);
    }

    public function test_rechaza_descuentos_invalidos_antes_de_crear_la_orden(): void
    {
        foreach ([-1, 70001, 'abc', '0.001'] as $descuento) {
            $this->postJson('/api/ordenes', $this->datos(['descuento' => $descuento]))
                ->assertUnprocessable()->assertJsonValidationErrors('descuento');
        }
        $this->assertDatabaseCount('ordenes_medicas', 0);
        $this->assertDatabaseCount('procedimientos', 0);
        $this->assertDatabaseCount('orden_remisiones', 0);
    }

    public function test_rechaza_abonos_superiores_al_total_descontado(): void
    {
        $this->postJson('/api/ordenes', $this->datos(['abono' => 65000]))
            ->assertUnprocessable()->assertJsonValidationErrors('abono');
        $this->assertDatabaseCount('ordenes_medicas', 0);
    }

    public function test_admite_descuento_total_y_ordenes_sin_descuento(): void
    {
        $this->postJson('/api/ordenes', $this->datos(['descuento' => 70000, 'abono' => 0]))
            ->assertCreated()->assertJsonPath('data.total_pagar', '0.00');
        $datos = $this->datos(['numero_orden' => 'SIN-DESCUENTO']);
        unset($datos['descuento']);
        $this->postJson('/api/ordenes', $datos)->assertCreated()
            ->assertJsonPath('data.descuento', '0.00')->assertJsonPath('data.total_pagar', '70000.00');
    }

    public function test_aplica_el_descuento_a_una_orden_solo_de_remisiones(): void
    {
        $this->postJson('/api/ordenes', $this->datos(['examenes' => [], 'descuento' => 5000, 'abono' => 25000]))
            ->assertCreated()->assertJsonPath('data.total', '30000.00')->assertJsonPath('data.total_pagar', '25000.00');
        $this->assertDatabaseCount('procedimientos', 0);
    }

    public function test_compara_centavos_sin_error_de_precision(): void
    {
        $this->examen->update(['valor' => '0.30']);
        $this->postJson('/api/ordenes', $this->datos([
            'examenes' => [['id' => $this->examen->id, 'cantidad' => 1]], 'remisiones' => [],
            'descuento' => '0.10', 'abono' => '0.20',
        ]))->assertCreated()->assertJsonPath('data.total_pagar', '0.20')->assertJsonPath('data.abono', '0.20');
    }

    public function test_editar_conserva_el_descuento_y_valida_el_nuevo_saldo(): void
    {
        $id = $this->postJson('/api/ordenes', $this->datos())->assertCreated()->json('data.id');
        $orden = Orden::findOrFail($id);
        $remision = $orden->remisiones()->sole();
        $edicion = [
            'examenes' => [$this->examen->id => 3], 'abono' => 20000,
            'remisiones' => [['id' => $remision->id, 'destino' => $remision->destino]],
        ];
        $this->put(route('ordenes.update', $orden), $edicion)->assertRedirect(route('ordenes.show', $orden));
        $this->assertSame('90000.00', $orden->fresh()->total);
        $this->assertSame('10000.00', $orden->fresh()->descuento);
        $this->assertSame('80000.00', $orden->fresh()->total_pagar);
        $this->putJson(route('ordenes.update', $orden), array_replace($edicion, ['abono' => 85000]))
            ->assertUnprocessable()->assertJsonValidationErrors('abono');
        $this->assertSame('20000.00', $orden->fresh()->abono);
    }

    public function test_reducir_el_subtotal_por_debajo_del_descuento_revierte_los_cambios(): void
    {
        $id = $this->postJson('/api/ordenes', $this->datos(['descuento' => 50000, 'abono' => 0]))->assertCreated()->json('data.id');
        $orden = Orden::findOrFail($id);
        $remision = $orden->remisiones()->sole();
        $this->putJson(route('ordenes.update', $orden), [
            'examenes' => [$this->examen->id => 0], 'abono' => 0,
            'remisiones' => [['id' => $remision->id, 'destino' => $remision->destino]],
        ])->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->assertSame('70000.00', $orden->fresh()->total);
        $this->assertSame('50000.00', $orden->fresh()->descuento);
        $this->assertSame(2, $orden->procedimientos()->count());
    }

    public function test_la_edicion_permite_actualizar_o_quitar_un_descuento(): void
    {
        $id = $this->postJson('/api/ordenes', $this->datos())->assertCreated()->json('data.id');
        $orden = Orden::findOrFail($id);
        $remision = $orden->remisiones()->sole();
        $edicion = ['examenes' => [$this->examen->id => 2], 'abono' => 20000,
            'remisiones' => [['id' => $remision->id, 'destino' => $remision->destino]]];
        $this->get(route('ordenes.edit', $orden))->assertOk()->assertSee('name="descuento"', false);
        $this->put(route('ordenes.update', $orden), $edicion + ['descuento' => 5000])->assertRedirect();
        $this->assertSame('5000.00', $orden->fresh()->descuento);
        $this->put(route('ordenes.update', $orden), $edicion + ['descuento' => null])->assertRedirect();
        $this->assertSame('0.00', $orden->fresh()->descuento);
    }

    public function test_la_ruta_web_persiste_el_descuento_y_el_pago_completo(): void
    {
        $this->postJson(route('ordenes.store'), $this->datos(['remisiones' => [], 'abono' => 5000, 'pago' => 'on']))
            ->assertCreated();
        $orden = Orden::where('numero', 'DESCUENTO-1')->sole();
        $this->assertSame('40000.00', $orden->total);
        $this->assertSame('10000.00', $orden->descuento);
        $this->assertSame('30000.00', $orden->abono);
        $this->assertSame(2, $orden->procedimientos()->count());
    }
}
