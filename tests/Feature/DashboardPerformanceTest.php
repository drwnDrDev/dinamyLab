<?php

namespace Tests\Feature;

use App\Estado;
use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Sede;
use App\Models\User;
use App\Services\ResumenDashboard;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DashboardPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sede $sede;

    private Sede $otraSede;

    private Examen $examen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
        $this->sede = Sede::factory()->create();
        $this->otraSede = Sede::factory()->create(['empresa_id' => $this->sede->empresa_id]);
        $this->user = User::factory()->create();
        $this->user->assignRole('prestador');
        Empleado::factory()->create(['user_id' => $this->user->id, 'empresa_id' => $this->sede->empresa_id])
            ->sedes()->attach($this->sede->id);
        $this->examen = Examen::factory()->create();
    }

    public function test_resume_en_sql_sin_duplicar_pacientes_y_excluye_procedimientos_eliminados(): void
    {
        $orden = $this->crearOrden();
        $this->crearProcedimiento($orden);
        $this->crearProcedimiento($orden, Estado::TERMINADO);
        $repetida = $this->crearOrden(paciente: $orden->paciente);
        $this->crearProcedimiento($repetida);
        $this->crearProcedimiento($orden)->delete();
        $this->crearProcedimiento($this->crearOrden($this->otraSede));

        $resumen = app(ResumenDashboard::class)->calcular($this->sede->id);

        $this->assertSame(3, $resumen['totalProcedimientos']);
        $this->assertSame(2, $resumen['totalPendientes']);
        $this->assertSame(1, $resumen['pacientesHoy']);
        $this->assertSame(3, $resumen['procedimientosByExamen']->sole()['count']);
        $this->assertSame(2, $resumen['pendientesByExamen']->sole()['count']);
        $this->assertSame(1, $resumen['procedimientosByEstado'][Estado::TERMINADO->value]);
    }

    public function test_miles_de_procedimientos_no_hidratan_modelos_ni_aumentan_las_consultas_del_resumen(): void
    {
        $plantilla = $this->crearProcedimiento($this->crearOrden())->getAttributes();
        unset($plantilla['id']);
        $hidratados = 0;
        Event::listen('eloquent.retrieved: '.Procedimiento::class, function () use (&$hidratados) {
            $hidratados++;
        });

        DB::enableQueryLog();
        app(ResumenDashboard::class)->calcular($this->sede->id);
        $consultasIniciales = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (range(1, 10) as $lote) {
            DB::table('procedimientos')->insert(array_fill(0, 200, $plantilla));
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resumen = app(ResumenDashboard::class)->calcular($this->sede->id);
        $consultasFinales = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(2001, $resumen['totalProcedimientos']);
        $this->assertSame(3, $consultasIniciales);
        $this->assertSame($consultasIniciales, $consultasFinales);
        $this->assertSame(0, $hidratados);
    }

    public function test_la_pagina_inicial_carga_cinco_ordenes_sin_procedimientos_ni_estadisticas(): void
    {
        foreach (range(1, 7) as $numero) {
            $this->crearProcedimiento($this->crearOrden());
        }
        $this->crearProcedimiento($this->crearOrden($this->otraSede));
        $hidratados = 0;
        Event::listen('eloquent.retrieved: '.Procedimiento::class, function () use (&$hidratados) {
            $hidratados++;
        });

        $this->mock(ResumenDashboard::class, function ($mock) {
            $mock->shouldReceive('ordenes')->with($this->sede->id)->andReturn((new ResumenDashboard)->ordenes($this->sede->id));
            $mock->shouldNotReceive('calcular');
        });
        $respuesta = $this->actingAs($this->user)->withSession(['sede' => $this->sede])
            ->get(route('inicio'))->assertOk()
            ->assertSee('Cargando estadísticas')
            ->assertSee(route('inicio.resumen'), false);
        $ordenes = $respuesta->viewData('ordenes');
        $this->assertSame(7, $ordenes->total());
        $this->assertCount(5, $ordenes->items());
        foreach ($ordenes as $orden) {
            $this->assertSame(1, $orden->procedimientos_count);
            $this->assertTrue($orden->relationLoaded('paciente'));
            $this->assertFalse($orden->relationLoaded('procedimientos'));
        }
        $this->assertSame(0, $hidratados);
        $this->get($ordenes->nextPageUrl())->assertOk()->assertSee('Mostrando 6–7 de 7');
    }

    public function test_el_resumen_carga_por_separado_y_escapa_nombres_de_examenes(): void
    {
        $this->examen->update(['nombre' => '<script>alert(1)</script>']);
        $this->crearProcedimiento($this->crearOrden());
        $respuesta = $this->actingAs($this->user)->withSession(['sede' => $this->sede])
            ->get(route('inicio.resumen'))->assertOk()
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee(route('examenes.lote', $this->examen), false);
        $this->assertSame(1, $respuesta->viewData('totalProcedimientos'));
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
    }

    public function test_el_resumen_vacio_no_falla_y_limita_las_barras_a_diez_examenes(): void
    {
        $this->actingAs($this->user)->withSession(['sede' => $this->sede])
            ->get(route('inicio.resumen'))->assertOk()->assertSee('Sin procedimientos en proceso.');
        $orden = $this->crearOrden();
        foreach (range(1, 12) as $numero) {
            $procedimiento = $this->crearProcedimiento($orden);
            $procedimiento->update(['examen_id' => Examen::factory()->create()->id]);
        }
        $respuesta = $this->get(route('inicio.resumen'))->assertOk()
            ->assertSee('Se muestran los 10 exámenes con más pendientes.');
        $this->assertSame(10, substr_count($respuesta->getContent(), 'aria-label="Procesar por lote:'));
        $this->assertSame(12, $respuesta->viewData('totalPendientes'));
    }

    public function test_resumen_y_api_rechazan_sede_ajena_o_ausente(): void
    {
        foreach ([null, $this->otraSede] as $sede) {
            $this->actingAs($this->user)->withSession(['sede' => $sede])
                ->get(route('inicio.resumen'))->assertForbidden();
            $this->getJson('/api/dashboard-data')->assertForbidden();
        }
    }

    public function test_la_api_pagina_ordenes_y_valida_el_limite(): void
    {
        foreach (range(1, 7) as $numero) {
            $this->crearProcedimiento($this->crearOrden());
        }
        $this->crearProcedimiento($this->crearOrden($this->otraSede));
        $this->crearOrden(); // La API también incluye órdenes sin procedimientos.
        $this->actingAs($this->user)->withSession(['sede' => $this->sede])
            ->getJson('/api/dashboard-data?per_page=3&page=2')->assertOk()
            ->assertJsonCount(3, 'ordenes')
            ->assertJsonPath('ordenesMeta.total', 8)
            ->assertJsonPath('ordenesMeta.current_page', 2)
            ->assertJsonPath('totalProcedimientos', 7)
            ->assertJsonPath('ordenes.0.procedimientos_count', 1)
            ->assertJsonMissingPath('ordenes.0.procedimientos');
        $this->getJson('/api/dashboard-data?per_page=51')->assertUnprocessable();
    }

    public function test_el_admin_conserva_el_resumen_global_y_el_agente_puede_cargar_su_resumen(): void
    {
        $this->crearProcedimiento($this->crearOrden());
        $this->crearProcedimiento($this->crearOrden($this->otraSede));
        $this->user->syncRoles('admin');
        $respuesta = $this->actingAs($this->user)->withSession(['sede' => null])
            ->get(route('inicio.resumen'))->assertOk();
        $this->assertSame(2, $respuesta->viewData('totalProcedimientos'));
        $this->get(route('inicio'))->assertOk();
        $this->getJson('/api/dashboard-data')->assertOk()->assertJsonPath('ordenesMeta.total', 2);

        $this->user->syncRoles('agente');
        $this->withSession(['sede' => $this->sede])->get(route('inicio.resumen'))
            ->assertOk()->assertDontSee('href="'.route('procedimientos').'"', false);
    }

    private function crearOrden(?Sede $sede = null, ?Persona $paciente = null): Orden
    {
        return Orden::create([
            'sede_id' => ($sede ?? $this->sede)->id,
            'numero' => fake()->unique()->numberBetween(1000, 99999),
            'paciente_id' => ($paciente ?? Persona::factory()->create())->id,
            'user_id' => $this->user->id,
            'total' => 0,
        ]);
    }

    private function crearProcedimiento(Orden $orden, Estado $estado = Estado::PROCESO): Procedimiento
    {
        return Procedimiento::create([
            'orden_id' => $orden->id,
            'sede_id' => $orden->sede_id,
            'examen_id' => $this->examen->id,
            'fecha' => now(),
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '14',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
            'estado' => $estado->value,
        ]);
    }
}
