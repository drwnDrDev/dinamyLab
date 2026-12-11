<?php

namespace Tests\Feature;

use App\Estado;
use App\Http\Controllers\ActividadController;
use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Resultado;
use App\Models\Sede;
use App\Models\User;
use App\Services\TrasladarPendientesRips;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrasladoPendientesRipsTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    private Empleado $empleado;

    private Sede $sede;

    private Orden $orden;

    private Examen $examen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
        User::factory()->create(); // user_id no equivale a empleado_id.
        $this->usuario = User::factory()->create();
        $this->usuario->assignRole('prestador');
        $this->sede = Sede::factory()->create();
        $this->empleado = Empleado::factory()->create(['user_id' => $this->usuario->id, 'empresa_id' => $this->sede->empresa_id]);
        $this->empleado->sedes()->attach($this->sede->id);
        $this->orden = Orden::create([
            'numero' => 'LAB-001', 'sede_id' => $this->sede->id, 'user_id' => $this->usuario->id,
            'paciente_id' => Persona::factory()->create()->id, 'total' => 70000, 'abono' => 20000, 'descuento' => 10000,
        ]);
        $this->examen = Examen::factory()->create(['valor' => 10000]);
        $this->actingAs($this->usuario)->withSession(['sede' => $this->sede]);
    }

    private function procedimiento(Estado $estado, array $atributos = []): Procedimiento
    {
        $p = $this->orden->procedimientos()->create(array_replace([
            'examen_id' => $this->examen->id, 'sede_id' => $this->sede->id, 'fecha' => now(),
            'empleado_id' => $this->empleado->id, 'estado' => $estado->value,
            'diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15', 'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01',
        ], $atributos));
        $cantidad = $this->orden->procedimientos()->where('examen_id', $p->examen_id)->count();
        $this->orden->examenes()->syncWithoutDetaching([$p->examen_id => ['cantidad' => $cantidad]]);

        return $p;
    }

    private function datosEnvio(): array
    {
        return ['sede_id' => $this->sede->id, 'fecha_inicio' => now()->startOfMonth()->toDateString(), 'fecha_fin' => now()->endOfMonth()->toDateString()];
    }

    public function test_terminar_manualmente_asigna_al_prestador_y_exporta_sin_crear_resultados(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk()
            ->assertJsonCount(1, 'usuarios.0.servicios.procedimientos')
            ->assertJsonPath('usuarios.0.servicios.procedimientos.0.numDocumentoIdentificacion', $this->empleado->numero_documento);
        $this->assertDatabaseCount('resultados', 0);
        $this->assertNotNull($p->fresh()->rips_envio_id);
        $this->get(route('resultados.reporte_pdf', $this->orden))->assertRedirect(route('resultados.reporte_orden', $this->orden));
        $this->assertNull($p->fresh()->resultados_pdf_descargado_at);
    }

    public function test_cambiar_estado_desde_el_detalle_tambien_identifica_al_responsable(): void
    {
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $this->patchJson(route('procedimientos.observaciones', $p), ['estado' => Estado::TERMINADO->value, 'observacion' => 'Realizado sin captura de resultados.'])
            ->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
    }

    public function test_la_finalizacion_manual_no_publica_datos_parciales_ni_al_entregar(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $p = $this->procedimiento(Estado::PROCESO);
        $parametro = Parametro::create(['nombre' => 'Valor parcial', 'slug' => 'manual-parcial', 'tipo_dato' => 'text', 'examen_id' => $this->examen->id]);
        Resultado::create(['procedimiento_id' => $p->id, 'parametro_id' => $parametro->id, 'resultado' => 'Dato parcial reservado']);
        $token = ActividadController::tokenImpresion(collect([$p]));
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->assertNotNull($p->fresh()->terminado_manualmente_at);
        $this->assertFalse($p->fresh()->tieneResultadosPublicados());
        $this->assertFalse(Procedimiento::conResultadosPublicados()->whereKey($p->id)->exists());
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::TERMINADO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->assertNotNull($p->fresh()->terminado_manualmente_at);
        $this->get(route('resultados.show', $p))->assertRedirect(route('procedimientos.show', $p));
        $this->get(route('resultados.reporte_orden', $this->orden))->assertOk()->assertDontSee('Dato parcial reservado');
        $this->get(route('resultados.reporte_pdf', $this->orden))->assertRedirect();
        $this->postJson(route('actividad.impresion'), ['token' => $token])->assertForbidden();
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk()->assertJsonCount(1, 'usuarios.0.servicios.procedimientos');
        $this->assertDatabaseHas('resultados', ['procedimiento_id' => $p->id, 'resultado' => 'Dato parcial reservado']);
        $this->assertNull($p->fresh()->resultados_pdf_descargado_at);
    }

    public function test_reabrir_y_capturar_resultados_publica_por_el_flujo_normal(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $p = $this->procedimiento(Estado::PROCESO);
        $parametro = Parametro::create(['nombre' => 'Resultado', 'slug' => 'manual-reabierto', 'tipo_dato' => 'text', 'examen_id' => $this->examen->id]);
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->patchJson(route('procedimientos.observaciones', $p), ['estado' => Estado::PROCESO->value, 'observacion' => 'Reabrir para capturar el resultado.'])->assertOk();
        $this->assertNull($p->fresh()->terminado_manualmente_at);
        $this->postJson(route('resultados.store', $p), ['resultados' => [$parametro->id => 'Valor validado']])->assertOk();
        $this->assertTrue($p->fresh()->tieneResultadosPublicados());
        $this->get(route('resultados.reporte_pdf', $this->orden))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_anulados_y_eliminados_no_se_exportan_ni_reciben_marca_o_envio(): void
    {
        $terminado = $this->procedimiento(Estado::TERMINADO);
        $anulado = $this->procedimiento(Estado::ANULADO, ['empleado_id' => null]);
        $eliminado = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $eliminado->delete();
        $this->get(route('reportes', $this->datosEnvio()))->assertOk()
            ->assertViewHas('procedimientos', fn ($filas) => (int) $filas->sum('total_procedimientos') === 1);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk()->assertJsonCount(1, 'usuarios.0.servicios.procedimientos');
        $this->assertNotNull($terminado->fresh()->rips_procesado_at);
        $this->assertNull($anulado->fresh()->rips_procesado_at);
        $this->assertNull($anulado->fresh()->rips_envio_id);
        $this->assertNull($eliminado->fresh()->rips_procesado_at);
        $this->assertNull($eliminado->fresh()->rips_envio_id);
        $this->get(route('reportes', $this->datosEnvio()))->assertOk()
            ->assertViewHas('procedimientos', fn ($filas) => $filas->isEmpty());
    }

    public function test_traslada_pendientes_con_los_mismos_ids_y_conserva_resultados_parciales_e_historial(): void
    {
        $terminado = $this->procedimiento(Estado::TERMINADO);
        $proceso = $this->procedimiento(Estado::PROCESO);
        $muestra = $this->procedimiento(Estado::MUESTRA);
        $pendiente = $this->procedimiento(Estado::PENDIENTE, ['prioridad_muestra' => 71]);
        $pendiente->forceFill(['prioridad_muestra' => 71])->saveQuietly();
        $proceso->observaciones()->create(['observacion' => 'Observación de la muestra conservada.']);
        $parametro = Parametro::create(['nombre' => 'Valor parcial', 'slug' => 'valor-parcial', 'tipo_dato' => 'text', 'examen_id' => $this->examen->id]);
        Resultado::create(['procedimiento_id' => $proceso->id, 'parametro_id' => $parametro->id, 'resultado' => 'Pendiente de validación']);
        $fecha = $proceso->fecha->toDateTimeString();
        $actualizacion = $proceso->fresh()->updated_at->toDateTimeString();
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $destino = $this->orden->ordenCopia()->sole();
        $this->assertSame('B-LAB-001', $destino->numero);
        $this->assertEqualsCanonicalizing([$proceso->id, $muestra->id, $pendiente->id], $destino->procedimientos()->pluck('id')->all());
        $this->assertSame([$terminado->id], $this->orden->procedimientos()->pluck('id')->all());
        $this->assertDatabaseCount('procedimientos', 4);
        $this->assertSame($fecha, $proceso->fresh()->fecha->toDateTimeString());
        $this->assertSame($actualizacion, $proceso->fresh()->updated_at->toDateTimeString());
        $this->assertSame(1, $proceso->observaciones()->count());
        $this->assertSame('Pendiente de validación', $proceso->resultado()->sole()->resultado);
        $this->assertSame(71, $pendiente->fresh()->prioridad_muestra);
        $this->assertNull($proceso->fresh()->rips_procesado_at);
        $this->assertNull($proceso->fresh()->rips_envio_id);
        $this->assertSame(3, $destino->examenes()->sole()->pivot->cantidad);
        $this->assertSame(1, $this->orden->examenes()->sole()->pivot->cantidad);
        $this->assertNotNull($this->orden->fresh()->terminada);
        $this->assertNull($destino->fresh()->terminada);
        $this->assertSame('0.00', $destino->abono);
        $this->assertSame('0.00', $destino->descuento);
        $this->assertSame('30000.00', $destino->total);
        $this->assertSame('10000.00', $this->orden->fresh()->descuento);
    }

    public function test_repetir_la_exportacion_no_duplica_ordenes_ni_procedimientos(): void
    {
        $this->procedimiento(Estado::TERMINADO);
        $p = $this->procedimiento(Estado::PROCESO);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertUnprocessable();
        $this->assertDatabaseCount('ordenes_medicas', 2);
        $this->assertDatabaseCount('procedimientos', 2);
        $this->assertDatabaseCount('rips_envios', 1);
        $this->assertSame($this->orden->ordenCopia()->sole()->id, $p->fresh()->orden_id);
    }

    public function test_reutiliza_la_continuacion_si_la_orden_original_recibe_otros_pendientes(): void
    {
        $this->procedimiento(Estado::TERMINADO);
        $p = $this->procedimiento(Estado::PROCESO);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $destino = $this->orden->ordenCopia()->sole();
        $this->procedimiento(Estado::TERMINADO);
        $nuevo = $this->procedimiento(Estado::PROCESO);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->assertDatabaseCount('ordenes_medicas', 2);
        $this->assertEqualsCanonicalizing([$p->id, $nuevo->id], $destino->procedimientos()->pluck('id')->all());
        $this->assertSame('20000.00', $destino->fresh()->total);
    }

    public function test_una_continuacion_tambien_puede_exportar_y_trasladar_lo_que_sigue_en_proceso(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->procedimiento(Estado::TERMINADO);
        $p = $this->procedimiento(Estado::PROCESO);
        $otro = $this->procedimiento(Estado::PROCESO);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $primera = $this->orden->ordenCopia()->sole();
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $segunda = $primera->ordenCopia()->sole();
        $this->assertSame('B-'.$primera->numero, $segunda->numero);
        $this->assertSame([$otro->id], $segunda->procedimientos()->pluck('id')->all());
        $this->assertDatabaseCount('procedimientos', 3);
        $this->assertNotNull($p->fresh()->rips_envio_id);
        $this->assertNull($otro->fresh()->rips_envio_id);
    }

    public function test_no_reutiliza_numero_de_una_orden_b_eliminada(): void
    {
        $reservada = $this->orden->replicate(['numero']);
        $reservada->numero = 'B-LAB-001';
        $reservada->save();
        $reservada->delete();
        $this->procedimiento(Estado::TERMINADO);
        $this->procedimiento(Estado::PROCESO);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->assertSame('B-LAB-001-1', $this->orden->ordenCopia()->sole()->numero);
    }

    public function test_un_error_despues_del_traslado_revierte_el_envio_y_el_movimiento(): void
    {
        $terminado = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $pendiente = $this->procedimiento(Estado::PROCESO);
        $this->mock(TrasladarPendientesRips::class, function ($mock) {
            $mock->shouldReceive('trasladar')->once()->andReturnUsing(function ($orden, $sedeId) {
                (new TrasladarPendientesRips)->trasladar($orden, $sedeId);
                throw new \RuntimeException('Fallo simulado después del traslado');
            });
        });
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertServerError();
        $this->assertDatabaseCount('ordenes_medicas', 1);
        $this->assertDatabaseCount('rips_envios', 0);
        $this->assertSame($this->orden->id, $pendiente->fresh()->orden_id);
        $this->assertNull($terminado->fresh()->rips_procesado_at);
        $this->assertNull($terminado->fresh()->empleado_id);
        $this->assertDatabaseMissing('eventos_actividad', ['evento' => 'rips.responsable_asignado']);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 0]);
    }

    public function test_filas_de_resultado_vacias_no_habilitan_la_impresion(): void
    {
        $p = $this->procedimiento(Estado::TERMINADO);
        $parametro = Parametro::create(['nombre' => 'Sin captura', 'slug' => 'sin-captura', 'tipo_dato' => 'text', 'examen_id' => $this->examen->id]);
        Resultado::create(['procedimiento_id' => $p->id, 'parametro_id' => $parametro->id, 'resultado' => '  ']);
        $this->assertFalse($p->fresh()->tieneResultadosPublicados());
        $this->get(route('resultados.show', $p))->assertRedirect(route('procedimientos.show', $p));
        $this->get(route('resultados.reporte_pdf', $this->orden))->assertRedirect();
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->assertNull($p->fresh()->resultados_pdf_descargado_at);
    }

    public function test_administracion_finaliza_con_el_prestador_global_sin_elegir(): void
    {
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('procedimientos.show', $p))->assertOk()->assertDontSee('name="empleado_id"', false);
        $this->patchJson(route('procedimientos.observaciones', $p), [
            'estado' => Estado::TERMINADO->value, 'observacion' => 'Finalización administrativa automática.',
        ])->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
    }

    public function test_el_agente_puede_consultar_un_terminado_manual_pero_no_imprimirlo(): void
    {
        $p = $this->procedimiento(Estado::TERMINADO);
        $this->usuario->syncRoles('agente');
        $this->get(route('ordenes.show', $this->orden))->assertOk()->assertSee($this->examen->nombre)
            ->assertDontSee('href="'.route('resultados.show', $p).'"', false);
        $this->get(route('procedimientos.show', $p))->assertOk();
        $this->get(route('resultados.show', $p))->assertRedirect(route('procedimientos.show', $p));
        $this->get(route('resultados.reporte_pdf', $this->orden))->assertRedirect();
    }

    public function test_no_sustituye_un_responsable_ya_asignado_al_finalizar(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $otro = Empleado::factory()->create(['empresa_id' => $this->sede->empresa_id]);
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => $otro->id]);
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->actingAs($this->usuario);
        $this->assertSame($otro->id, $p->fresh()->empleado_id);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk()
            ->assertJsonPath('usuarios.0.servicios.procedimientos.0.numDocumentoIdentificacion', $otro->numero_documento);
    }

    public function test_no_se_puede_sustituir_el_predeterminado_con_un_campo_enviado_manualmente(): void
    {
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $otroUsuario = User::factory()->create();
        $otroUsuario->assignRole('prestador');
        $ajeno = Empleado::factory()->create(['user_id' => $otroUsuario->id, 'empresa_id' => $this->sede->empresa_id]);
        $ajeno->sedes()->attach(Sede::factory()->create()->id);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->patchJson(route('procedimientos.observaciones', $p), [
            'estado' => Estado::TERMINADO->value, 'observacion' => 'Ignorar responsable enviado por el cliente.', 'empleado_id' => $ajeno->id,
        ])->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
    }

    public function test_el_formulario_muestra_el_motivo_real_si_faltan_datos_del_responsable(): void
    {
        $this->empleado->update(['numero_documento' => '']);
        $p = $this->procedimiento(Estado::TERMINADO);
        $this->from(route('reportes'))->post(route('descargar.rips'), $this->datosEnvio())
            ->assertRedirect(route('reportes'))->assertSessionHasErrors('empleado_id');
        $this->get(route('reportes'))->assertOk()
            ->assertSee('No se pudo generar el RIPS')
            ->assertSee('1 procedimiento(s) sin un profesional con tipo y número de documento')
            ->assertSee('Orden LAB-001, procedimiento #'.$p->id)
            ->assertSee('href="'.route('procedimientos.show', $p).'"', false);
        $this->assertNull($p->fresh()->rips_envio_id);
        $this->assertDatabaseCount('rips_envios', 0);
    }

    public function test_el_responsable_automatico_solo_completa_los_exportables_sin_asignacion(): void
    {
        $otro = Empleado::factory()->create(['empresa_id' => $this->sede->empresa_id]);
        $asignado = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => $otro->id]);
        $sinAsignar = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $pendiente = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $anulado = $this->procedimiento(Estado::ANULADO, ['empleado_id' => null]);
        $fueraDePeriodo = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null, 'fecha' => now()->subMonths(2)]);
        $otraSede = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null, 'sede_id' => Sede::factory()->create()->id]);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())
            ->assertOk()->assertJsonCount(2, 'usuarios.0.servicios.procedimientos');
        $this->assertSame($this->empleado->id, $sinAsignar->fresh()->empleado_id);
        $this->assertSame($otro->id, $asignado->fresh()->empleado_id);
        foreach ([$pendiente, $anulado, $fueraDePeriodo, $otraSede] as $p) {
            $this->assertNull($p->fresh()->empleado_id);
            $this->assertNull($p->fresh()->rips_envio_id);
        }
        $this->assertDatabaseHas('eventos_actividad', ['evento' => 'rips.responsable_asignado']);
    }

    public function test_admin_exporta_sin_elegir_responsable(): void
    {
        $p = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('reportes'))->assertOk()->assertDontSee('name="empleado_id"', false);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
    }

    public function test_exportar_usa_el_primer_prestador_global_aunque_no_pertenezca_a_la_sede(): void
    {
        $p = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $this->empleado->sedes()->detach($this->sede->id);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->postJson(route('descargar.rips'), $this->datosEnvio())
            ->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        $this->assertDatabaseCount('rips_envios', 1);
    }

    public function test_agente_exporta_con_la_asignacion_automatica_del_sistema(): void
    {
        $p = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $agente = User::factory()->create();
        $agente->assignRole('agente');
        $empleadoAgente = Empleado::factory()->create(['user_id' => $agente->id, 'empresa_id' => $this->sede->empresa_id]);
        $empleadoAgente->sedes()->attach($this->sede->id);
        $this->actingAs($agente)->get(route('reportes'))->assertOk()->assertDontSee('id="empleado_id_rips"', false);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
    }

    public function test_no_sobrescribe_identificaciones_incompletas_y_revierte_asignaciones_si_el_lote_no_es_valido(): void
    {
        $otro = Empleado::factory()->create(['empresa_id' => $this->sede->empresa_id, 'numero_documento' => '']);
        $incompleto = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => $otro->id]);
        $sinAsignar = $this->procedimiento(Estado::TERMINADO, ['empleado_id' => null]);
        $this->postJson(route('descargar.rips'), $this->datosEnvio())
            ->assertUnprocessable()->assertJsonValidationErrors('procedimientos.'.$incompleto->id.'.empleado_id');
        $this->assertSame($otro->id, $incompleto->fresh()->empleado_id);
        $this->assertNull($sinAsignar->fresh()->empleado_id);
        $this->assertDatabaseMissing('eventos_actividad', ['evento' => 'rips.responsable_asignado']);
        $this->assertDatabaseCount('rips_envios', 0);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 0]);
    }

    public function test_otro_prestador_no_puede_avanzar_el_estado_desde_la_orden(): void
    {
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $otroUsuario = User::factory()->create();
        $otroUsuario->assignRole('prestador');
        $otro = Empleado::factory()->create(['user_id' => $otroUsuario->id, 'empresa_id' => $this->sede->empresa_id]);
        $otro->sedes()->attach($this->sede->id);
        $this->empleado->sedes()->detach($this->sede->id);
        $this->actingAs($otroUsuario)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])
            ->assertForbidden();
        $this->assertNull($p->fresh()->empleado_id);
        $this->assertSame(Estado::PROCESO->value, $p->fresh()->estado);
    }

    public function test_los_errores_de_lotes_grandes_resumen_el_total_sin_saturar_la_sesion(): void
    {
        $this->empleado->update(['numero_documento' => '']);
        foreach (range(1, 25) as $indice) {
            $this->procedimiento(Estado::TERMINADO);
        }
        $respuesta = $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertUnprocessable();
        $this->assertCount(21, $respuesta->json('errors'));
        $this->assertStringContainsString('25 procedimiento', $respuesta->json('errors.empleado_id.0'));
        $this->assertDatabaseCount('rips_envios', 0);
    }

    public function test_admin_no_tiene_selectores_y_el_responsable_se_guarda_al_terminar_o_entregar(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        foreach ([Estado::TERMINADO, Estado::ENTREGADO] as $estado) {
            $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
            foreach ([route('procedimientos.show', $p), route('ordenes.show', $this->orden)] as $url) {
                $this->get($url)->assertOk()->assertDontSee('name="empleado_id"', false);
            }
            $this->patchJson(route('procedimientos.observaciones', $p), [
                'estado' => $estado->value, 'observacion' => 'Finalización con responsable predeterminado.',
            ])->assertOk();
            $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        }
        $this->postJson(route('descargar.rips'), $this->datosEnvio())->assertOk()->assertJsonCount(2, 'usuarios.0.servicios.procedimientos');
    }

    public function test_avanzar_desde_la_orden_tambien_persiste_el_primer_prestador_para_admin(): void
    {
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $otroUsuario = User::factory()->create();
        $otroUsuario->assignRole('prestador');
        $otro = Empleado::factory()->create(['user_id' => $otroUsuario->id, 'empresa_id' => $this->sede->empresa_id]);
        $otro->sedes()->attach($this->sede->id);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->patch(route('procedimientos.avanzar-estado', $p), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->assertSame($this->empleado->id, $p->fresh()->empleado_id);
        $asignado = $this->procedimiento(Estado::PROCESO, ['empleado_id' => $otro->id]);
        $this->patch(route('procedimientos.avanzar-estado', $asignado), ['estado_actual' => Estado::PROCESO->value])->assertRedirect();
        $this->assertSame($otro->id, $asignado->fresh()->empleado_id);
        $seleccionExplicita = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $this->patch(route('procedimientos.avanzar-estado', $seleccionExplicita), ['estado_actual' => Estado::PROCESO->value, 'empleado_id' => $otro->id])->assertRedirect();
        $this->assertSame($this->empleado->id, $seleccionExplicita->fresh()->empleado_id);
    }

    public function test_un_primer_prestador_sin_identificacion_no_es_reemplazado_por_el_segundo(): void
    {
        $this->empleado->update(['numero_documento' => '']);
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $validoUsuario = User::factory()->create();
        $validoUsuario->assignRole('prestador');
        $valido = Empleado::factory()->create(['user_id' => $validoUsuario->id, 'empresa_id' => $this->sede->empresa_id]);
        $valido->sedes()->attach($this->sede->id);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->patchJson(route('procedimientos.observaciones', $p), [
            'estado' => Estado::TERMINADO->value, 'observacion' => 'Primer profesional incompleto.',
        ])->assertUnprocessable()->assertJsonValidationErrors('empleado_id');
        $this->assertSame(Estado::PROCESO->value, $p->fresh()->estado);
        $this->assertNull($p->fresh()->empleado_id);
    }

    public function test_admin_recibe_un_error_claro_si_no_hay_prestador_registrado(): void
    {
        $this->usuario->removeRole('prestador');
        $p = $this->procedimiento(Estado::PROCESO, ['empleado_id' => null]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->patchJson(route('procedimientos.observaciones', $p), [
            'estado' => Estado::TERMINADO->value, 'observacion' => 'Sin profesional disponible.',
        ])->assertUnprocessable()->assertJsonValidationErrors('empleado_id');
        $this->assertSame(Estado::PROCESO->value, $p->fresh()->estado);
        $this->assertNull($p->fresh()->empleado_id);
    }
}
