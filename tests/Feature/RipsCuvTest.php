<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\EventoActividad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Resultado;
use App\Models\RipsEnvio;
use App\Models\Sede;
use App\Models\TipoDocumento;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RipsCuvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
    }

    public function test_asocia_el_cuv_a_todos_los_enviados_y_excluye_pendientes_y_anulados(): void
    {
        [$envio, $terminado, $entregado, $pendiente, $anulado] = $this->crearEnvio();
        $this->assertNull($terminado->fresh()->cuv);
        $this->get(route('reportes.cuv.show', $envio))->assertOk()->assertSee('CUV pendiente de registrar.');
        $cuv = hash('sha384', 'respuesta sintetica aprobada');
        $this->postJson(route('rips.cuv.store'), $this->respuesta($envio, strtoupper($cuv)))
            ->assertOk()->assertJsonPath('cuv', $cuv)->assertJsonPath('numero_factura', $envio->numero_factura);

        $this->assertSame($cuv, $terminado->fresh()->cuv);
        $this->assertSame($cuv, $entregado->fresh()->cuv);
        $this->assertNull($pendiente->fresh()->cuv);
        $this->assertNull($anulado->fresh()->cuv);
        $this->assertNull($anulado->fresh()->rips_procesado_at);
        $this->assertNull($anulado->fresh()->rips_envio_id);
        $this->assertNotNull($envio->fresh()->cuv_registrado_at);
        $this->assertSame(auth()->id(), $envio->fresh()->cuv_registrado_por);
        $this->get(route('procedimientos.show', $terminado))->assertOk()->assertDontSee($cuv);
        $this->get(route('ordenes.show', $terminado->orden))->assertOk()->assertDontSee($cuv);
        $this->get(route('reportes'))->assertOk()->assertDontSee($cuv)->assertDontSee('respuesta_validacion')->assertSee(route('reportes.cuv.index'));
        $this->get(route('reportes.cuv.index'))->assertOk()->assertSee($cuv)->assertSee(route('reportes.cuv.show', $envio));
        $this->get(route('reportes.cuv.show', $envio))->assertOk()->assertSee($cuv)
            ->assertSee('Factura del envío')->assertSee('Procedimientos incluidos en el RIPS')
            ->assertViewHas('procedimientos', fn ($procedimientos) => $procedimientos->total() === 2
                && $procedimientos->pluck('id')->all() === [$terminado->id, $entregado->id]);

        $evento = EventoActividad::where('evento', 'rips.cuv_registrado')->sole();
        $this->assertEquals($envio->id, $evento->recurso_id);
        $this->assertEquals($envio->sede_id, $evento->sede_id);
        $this->assertSame(2, $evento->detalles['cantidad_procedimientos']);
        $this->assertArrayNotHasKey('respuesta_validacion', $evento->detalles);
    }

    public function test_la_consulta_de_resultados_del_agente_se_mantiene_separada_del_cuv(): void
    {
        [$envio, $procedimiento] = $this->crearEnvio();
        $cuv = hash('sha384', 'cuv de resultado');
        $parametro = Parametro::create([
            'nombre' => 'Valor de prueba', 'slug' => 'valor-prueba-cuv', 'tipo_dato' => 'number',
            'examen_id' => $procedimiento->examen_id,
        ]);
        Resultado::create(['parametro_id' => $parametro->id, 'procedimiento_id' => $procedimiento->id, 'resultado' => '10']);
        $this->postJson(route('rips.cuv.store'), $this->respuesta($envio, $cuv))->assertOk();
        auth()->user()->syncRoles(['agente']);
        $this->withSession(['sede' => $envio->sede])->get(route('resultados.show', $procedimiento))
            ->assertOk()->assertDontSee($cuv)->assertDontSee('Factura RIPS: '.$envio->numero_factura);
        $this->get(route('reportes.cuv.show', $envio))->assertOk()->assertSee($cuv);
    }

    public function test_repetir_la_respuesta_es_idempotente_y_no_permite_reemplazar_el_cuv(): void
    {
        $this->freezeTime();
        [$envio] = $this->crearEnvio();
        $cuv = hash('sha384', 'primer cuv');
        $datos = $this->respuesta($envio, $cuv);
        $this->postJson(route('rips.cuv.store'), $datos)->assertOk();
        $fecha = $envio->fresh()->cuv_registrado_at;
        $this->travel(1)->hours();
        $this->postJson(route('rips.cuv.store'), $datos)->assertOk();
        $this->assertTrue($fecha->equalTo($envio->fresh()->cuv_registrado_at));
        $this->assertSame(1, EventoActividad::where('evento', 'rips.cuv_registrado')->count());

        $this->postJson(route('rips.cuv.store'), $this->respuesta($envio, hash('sha384', 'otro cuv')))
            ->assertUnprocessable()->assertJsonValidationErrors('respuesta_validacion');
        $this->assertSame($cuv, $envio->fresh()->cuv);
    }

    public function test_no_reutiliza_un_cuv_en_otro_envio_ni_modifica_sus_procedimientos(): void
    {
        [$envio] = $this->crearEnvio();
        $cuv = hash('sha384', 'cuv unico');
        $this->postJson(route('rips.cuv.store'), $this->respuesta($envio, $cuv))->assertOk();
        [$otro, $procedimiento] = $this->crearEnvio();
        $this->postJson(route('rips.cuv.store'), $this->respuesta($otro, $cuv))
            ->assertUnprocessable()->assertJsonValidationErrors('respuesta_validacion');
        $this->assertNull($otro->fresh()->cuv);
        $this->assertNull($procedimiento->fresh()->cuv);
        $this->assertSame($cuv, $envio->fresh()->cuv);
    }

    public function test_rechaza_respuestas_fallidas_incompletas_y_codigos_invalidos(): void
    {
        [$envio] = $this->crearEnvio();
        $base = json_decode($this->respuesta($envio, hash('sha384', 'cuv valido'))['respuesta_validacion'], true);
        $casos = [
            ['ResultState' => false], ['ResultState' => 'true'], ['ResultState' => 1],
            ['CodigoUnicoValidacion' => 'No aplica a paquetes procesados en estado [RECHAZADO]'],
            ['CodigoUnicoValidacion' => str_repeat('g', 96)], ['CodigoUnicoValidacion' => str_repeat('a', 95)],
            ['CodigoUnicoValidacion' => str_repeat('a', 97)], ['CodigoUnicoValidacion' => null],
            ['NumFactura' => 'FACTURAINEXISTENTE'], ['NumFactura' => ['incorrecta']],
        ];
        foreach ($casos as $cambio) {
            $this->postJson(route('rips.cuv.store'), ['respuesta_validacion' => json_encode(array_replace($base, $cambio))])
                ->assertUnprocessable()->assertJsonValidationErrors('respuesta_validacion');
        }
        foreach (['{malformado', 'null', '[]', '"texto"', '{}'] as $invalido) {
            $this->postJson(route('rips.cuv.store'), ['respuesta_validacion' => $invalido])
                ->assertUnprocessable()->assertJsonValidationErrors('respuesta_validacion');
        }
        $this->assertNull($envio->fresh()->cuv);
        $this->assertSame(0, EventoActividad::where('evento', 'rips.cuv_registrado')->count());
    }

    public function test_agente_solo_registra_y_consulta_envios_de_su_sede_activa(): void
    {
        [$propio] = $this->crearEnvio();
        $usuario = auth()->user();
        [$ajeno] = $this->crearEnvio();
        $usuario->syncRoles(['agente']);
        $this->actingAs($usuario)->withSession(['sede' => $propio->sede]);
        $this->postJson(route('rips.cuv.store'), $this->respuesta($ajeno, hash('sha384', 'ajeno')))
            ->assertUnprocessable();
        $this->assertNull($ajeno->fresh()->cuv);
        $this->get(route('reportes.cuv.index'))->assertOk()->assertSee($propio->numero_factura)->assertDontSee($ajeno->numero_factura);
        $this->get(route('reportes.cuv.show', $propio))->assertOk()->assertSee($propio->numero_factura);
        $this->get(route('reportes.cuv.show', $ajeno))->assertForbidden();
        $this->postJson(route('rips.cuv.store'), $this->respuesta($propio, hash('sha384', 'propio')))->assertOk();

        $this->withSession(['sede' => $ajeno->sede])
            ->postJson(route('rips.cuv.store'), $this->respuesta($ajeno, hash('sha384', 'ajeno')))->assertForbidden();
    }

    public function test_exige_permiso_de_reportes_y_autenticacion(): void
    {
        [$envio] = $this->crearEnvio();
        $datos = $this->respuesta($envio, hash('sha384', 'permisos'));
        $usuario = auth()->user();
        $usuario->syncRoles(['contable']);
        $this->postJson(route('rips.cuv.store'), $datos)->assertForbidden();
        $this->get(route('reportes.cuv.index'))->assertForbidden();
        $this->get(route('reportes.cuv.show', $envio))->assertForbidden();
        auth()->logout();
        $this->postJson(route('rips.cuv.store'), $datos)->assertUnauthorized();
        $this->get(route('reportes.cuv.index'))->assertRedirect(route('login'));
        $this->get(route('reportes.cuv.show', $envio))->assertRedirect(route('login'));
        $this->assertNull($envio->fresh()->cuv);
    }

    public function test_formulario_confirma_el_registro_y_vuelve_al_detalle_del_envio(): void
    {
        [$envio] = $this->crearEnvio();
        $this->post(route('rips.cuv.store'), $this->respuesta($envio, hash('sha384', 'formulario')) + ['envio_id' => $envio->id])
            ->assertRedirect(route('reportes.cuv.show', $envio))->assertSessionHas('success');
    }

    public function test_una_respuesta_rechazada_no_se_guarda_en_la_sesion(): void
    {
        [$envio] = $this->crearEnvio();
        $this->from(route('reportes.cuv.show', $envio))->post(route('rips.cuv.store'), [
            'respuesta_validacion' => json_encode([
                'ResultState' => false, 'NumFactura' => $envio->numero_factura,
                'ResultadosValidacion' => [['Observaciones' => 'Contenido sensible sintético']],
            ]),
        ])->assertRedirect(route('reportes.cuv.show', $envio))->assertSessionHasErrors('respuesta_validacion');
        $this->assertArrayNotHasKey('respuesta_validacion', session()->getOldInput());
    }

    public function test_migracion_desvincula_anulados_anteriores_y_conserva_su_bloqueo(): void
    {
        [$envio, $terminado, , , $anulado] = $this->crearEnvio();
        $migracion = require database_path('migrations/2026_12_01_000100_add_cuv_to_rips_envios.php');
        // SQLite reconstruye la tabla al retirar columnas con claves foráneas.
        // Diferir su comprobación permite simular la actualización con datos previos.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        $migracion->down();
        DB::table('procedimientos')->where('id', $anulado->id)->update(['rips_envio_id' => $envio->id, 'rips_procesado_at' => now()]);
        $migracion->up();

        $this->assertNull($anulado->fresh()->rips_envio_id);
        $this->assertNotNull($anulado->fresh()->rips_procesado_at);
        $this->assertSame($envio->id, $terminado->fresh()->rips_envio_id);
        $this->assertNull($envio->fresh()->cuv);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_indice_unico_tambien_impide_duplicados_fuera_del_controlador(): void
    {
        [$envio] = $this->crearEnvio();
        [$otro] = $this->crearEnvio();
        $cuv = hash('sha384', 'indice unico');
        $this->postJson(route('rips.cuv.store'), $this->respuesta($envio, $cuv))->assertOk();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('rips_envios')->where('id', $otro->id)->update(['cuv' => $cuv]);
    }

    public function test_el_index_busca_por_factura_y_cuv_y_filtra_los_pendientes(): void
    {
        [$registrado] = $this->crearEnvio();
        $cuv = hash('sha384', 'busqueda cuv');
        $this->postJson(route('rips.cuv.store'), $this->respuesta($registrado, $cuv))->assertOk();
        [$pendiente] = $this->crearEnvio();

        $this->get(route('reportes.cuv.index', ['busqueda' => strtolower($registrado->numero_factura)]))
            ->assertOk()->assertSee($registrado->numero_factura)->assertDontSee($pendiente->numero_factura);
        $this->get(route('reportes.cuv.index', ['busqueda' => strtoupper($cuv)]))
            ->assertOk()->assertSee($registrado->numero_factura)->assertDontSee($pendiente->numero_factura);
        $this->get(route('reportes.cuv.index', ['estado' => 'pendiente']))
            ->assertOk()->assertSee($pendiente->numero_factura)->assertDontSee($registrado->numero_factura);
        $this->get(route('reportes.cuv.index', ['estado' => 'registrado']))
            ->assertOk()->assertSee($registrado->numero_factura)->assertDontSee($pendiente->numero_factura);
        $this->get(route('reportes.cuv.index', ['busqueda' => 'SINRESULTADOS']))
            ->assertOk()->assertSee('No se encontraron envíos para estos filtros.');
    }

    public function test_el_index_pagina_y_conserva_los_filtros(): void
    {
        [$envio] = $this->crearEnvio();
        for ($indice = 1; $indice <= 20; $indice++) {
            RipsEnvio::create([
                'sede_id' => $envio->sede_id, 'user_id' => auth()->id(), 'numero_factura' => 'PAGINA'.$indice,
                'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-17',
            ]);
        }
        $this->get(route('reportes.cuv.index', ['estado' => 'pendiente']))->assertOk()
            ->assertViewHas('envios', fn ($envios) => $envios->count() === 20 && $envios->total() === 21
                && str_contains($envios->nextPageUrl(), 'estado=pendiente'));
        $this->get(route('reportes.cuv.index', ['estado' => 'pendiente', 'page' => 2]))->assertOk()
            ->assertViewHas('envios', fn ($envios) => $envios->count() === 1);
    }

    public function test_el_detalle_pendiente_contiene_el_formulario_con_la_factura_del_envio(): void
    {
        [$envio] = $this->crearEnvio();
        $this->get(route('reportes.cuv.show', $envio))->assertOk()
            ->assertSee('Registrar CUV de esta factura')->assertSee($envio->numero_factura)
            ->assertSee('name="envio_id" value="'.$envio->id.'"', false);
        $cuv = hash('sha384', 'detalle registrado');
        $this->post(route('rips.cuv.store'), $this->respuesta($envio, $cuv) + ['envio_id' => $envio->id])
            ->assertRedirect(route('reportes.cuv.show', $envio));
        $this->get(route('reportes.cuv.show', $envio))->assertOk()
            ->assertSee($cuv)->assertDontSee('name="respuesta_validacion"', false);
    }

    public function test_rechaza_la_respuesta_de_otra_factura_desde_el_detalle_actual(): void
    {
        [$actual] = $this->crearEnvio();
        [$otro] = $this->crearEnvio();
        $this->from(route('reportes.cuv.show', $actual))->post(route('rips.cuv.store'),
            $this->respuesta($otro, hash('sha384', 'otra factura')) + ['envio_id' => $actual->id]
        )->assertRedirect(route('reportes.cuv.show', $actual))->assertSessionHasErrors('respuesta_validacion');
        $this->assertNull($actual->fresh()->cuv);
        $this->assertNull($otro->fresh()->cuv);
    }

    public function test_no_muestra_el_cuv_de_otro_envio_en_el_detalle(): void
    {
        [$primero] = $this->crearEnvio();
        [$segundo, $procedimientoSegundo] = $this->crearEnvio();
        $cuvPrimero = hash('sha384', 'primer detalle');
        $cuvSegundo = hash('sha384', 'segundo detalle');
        $this->postJson(route('rips.cuv.store'), $this->respuesta($primero, $cuvPrimero))->assertOk();
        $this->postJson(route('rips.cuv.store'), $this->respuesta($segundo, $cuvSegundo))->assertOk();
        $this->get(route('reportes.cuv.show', $primero))->assertOk()->assertSee($cuvPrimero)
            ->assertDontSee($cuvSegundo)->assertDontSee($procedimientoSegundo->examen->nombre);
        $this->get(route('reportes.cuv.show', 99999999))->assertNotFound();
    }

    private function respuesta(RipsEnvio $envio, string $cuv): array
    {
        return ['respuesta_validacion' => json_encode([
            'ResultState' => true, 'NumFactura' => $envio->numero_factura,
            'CodigoUnicoValidacion' => $cuv, 'ResultadosValidacion' => [],
        ], JSON_THROW_ON_ERROR)];
    }

    private function crearEnvio(): array
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('admin');
        $this->actingAs($usuario);
        $sede = Sede::factory()->create();
        $empleado = Empleado::factory()->create([
            'user_id' => $usuario->id, 'empresa_id' => $sede->empresa_id,
            'tipo_documento_id' => TipoDocumento::idPorCodigoRips('CC'),
        ]);
        $empleado->sedes()->attach($sede->id);
        $orden = Orden::create([
            'sede_id' => $sede->id, 'paciente_id' => Persona::factory()->create()->id,
            'user_id' => $usuario->id, 'numero' => 'CUV-'.$sede->id, 'total' => 0,
        ]);
        $procedimientos = [];
        foreach (['terminado', 'entregado', 'en proceso', 'anulado'] as $estado) {
            $procedimientos[] = $orden->procedimientos()->create([
                'empleado_id' => $empleado->id, 'examen_id' => Examen::factory()->create()->id,
                'sede_id' => $sede->id, 'fecha' => '2026-11-10 12:00:00', 'estado' => $estado,
                'diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15',
                'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01',
            ]);
        }
        $this->postJson(route('descargar.rips'), [
            'sede_id' => $sede->id, 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-17',
        ])->assertOk();

        return [$procedimientos[0]->fresh()->ripsEnvio, ...$procedimientos];
    }
}
