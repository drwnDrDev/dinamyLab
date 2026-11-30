<?php

namespace Tests\Feature;

use App\Estado;
use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Resultado;
use App\Models\Sede;
use App\Models\User;
use App\Services\ConstruirReporteResultados;
use Carbon\Carbon;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FechasReporteResultadosTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sede $sede;

    private Examen $examen;

    private Parametro $parametro;

    private Orden $orden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00'));
        $this->sede = Sede::factory()->create();
        $this->user = User::factory()->create();
        $this->user->assignRole('prestador');
        $empleado = Empleado::factory()->create([
            'user_id' => $this->user->id,
            'empresa_id' => $this->sede->empresa_id,
            'tipo_documento_id' => 1,
        ]);
        $empleado->sedes()->attach($this->sede);
        $this->examen = Examen::factory()->create();
        $this->parametro = Parametro::create([
            'nombre' => 'Resultado', 'slug' => 'resultado-fechas',
            'tipo_dato' => 'text', 'examen_id' => $this->examen->id,
        ]);
        $this->orden = Orden::create([
            'sede_id' => $this->sede->id,
            'numero' => 'FECHA-1',
            'paciente_id' => Persona::factory()->create()->id,
            'total' => 0,
            'user_id' => $this->user->id,
        ]);
        $this->actingAs($this->user)->withSession(['sede' => $this->sede]);
    }

    private function procedimiento(array $atributos = [], bool $conResultado = false): Procedimiento
    {
        $procedimiento = Procedimiento::create([
            'orden_id' => $this->orden->id,
            'examen_id' => $this->examen->id,
            'sede_id' => $this->sede->id,
            'fecha' => now()->subDays(5),
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '14',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
            'estado' => $conResultado ? Estado::TERMINADO->value : Estado::PROCESO->value,
            'empleado_id' => $conResultado ? $this->user->empleado->id : null,
            ...$atributos,
        ]);
        if ($conResultado) {
            Resultado::create([
                'procedimiento_id' => $procedimiento->id,
                'parametro_id' => $this->parametro->id,
                'resultado' => 'Negativo',
            ]);
        }

        return $procedimiento;
    }

    public function test_el_formulario_inicia_la_fecha_de_atencion_con_la_creacion_de_la_orden(): void
    {
        $procedimiento = $this->procedimiento();
        $this->orden->forceFill([
            'created_at' => Carbon::parse('2026-11-27 08:15:00'),
        ])->saveQuietly();

        $this->get(route('resultados.create', $procedimiento))
            ->assertOk()
            ->assertSee('value="2026-11-27T08:15"', false);
    }

    public function test_el_formulario_respeta_la_fecha_ingresada_al_guardar_el_resultado(): void
    {
        $procedimiento = $this->procedimiento();
        $this->post(route('resultados.store', $procedimiento), [
            'fecha_procedimiento' => '2026-10-31T16:25',
            $this->parametro->id => 'Negativo',
        ])->assertRedirect(route('resultados.show', $procedimiento));

        $this->assertSame('2026-10-31 16:25:00', $procedimiento->fresh()->fecha->toDateTimeString());
        $this->assertSame(Estado::TERMINADO->value, $procedimiento->fresh()->estado);
        $reporte = app(ConstruirReporteResultados::class)->paraOrden($this->orden);
        $this->assertSame('31-10-2026 16:25', $reporte['fecha_reporte']);
        $this->assertSame('31-10-2026 16:25', $reporte['examenes'][0]['fecha_validacion']);
    }

    public function test_sin_fecha_explicita_se_fija_la_hora_de_guardado_en_web_y_api(): void
    {
        foreach (['web', 'api'] as $canal) {
            $procedimiento = $this->procedimiento();
            $url = $canal === 'web' ? route('resultados.store', $procedimiento) : "/api/resultados/{$procedimiento->id}";
            $this->postJson($url, ['resultados' => [$this->parametro->id => 'Negativo']])->assertOk();
            $this->assertSame('2026-11-28 10:00:00', $procedimiento->fresh()->fecha->toDateTimeString());
        }
    }

    public function test_la_api_respeta_la_fecha_tanto_en_json_como_en_formulario(): void
    {
        foreach ([true, false] as $json) {
            $procedimiento = $this->procedimiento();
            $datos = ['fecha_procedimiento' => '2026-10-31T16:25', 'resultados' => [$this->parametro->id => 'Negativo']];
            $url = "/api/resultados/{$procedimiento->id}";
            if ($json) {
                $this->postJson($url, $datos)->assertOk();
            } else {
                $this->post($url, $datos)->assertRedirect(route('resultados.show', $procedimiento));
            }
            $this->assertSame('2026-10-31 16:25:00', $procedimiento->fresh()->fecha->toDateTimeString());
        }
    }

    public function test_el_lote_fija_la_fecha_al_guardar_y_la_conserva_en_revisiones(): void
    {
        $procedimiento = $this->procedimiento();
        $this->postJson(route('examenes.lote.store', $this->examen), [
            'procedimientos' => [['id' => $procedimiento->id, 'resultados' => [$this->parametro->id => 'Negativo']]],
        ])->assertOk()->assertJsonPath('cantidad', 1);
        $this->travel(3)->days();
        $this->get(route('resultados.show', $procedimiento))->assertOk()->assertSee('28-11-2026 10:00');
        $this->assertSame('2026-11-28 10:00:00', $procedimiento->fresh()->fecha->toDateTimeString());
    }

    public function test_agregar_otro_parametro_o_corregir_un_resultado_no_reemplaza_la_fecha(): void
    {
        $procedimiento = $this->procedimiento(['fecha' => '2026-10-31 16:25:00'], true);
        $parametroNuevo = Parametro::create([
            'nombre' => 'Observación', 'slug' => 'observacion-fechas',
            'tipo_dato' => 'text', 'examen_id' => $this->examen->id,
        ]);
        $this->postJson("/api/resultados/{$procedimiento->id}", [
            'fecha_procedimiento' => '2026-11-28T09:00',
            'resultados' => [$parametroNuevo->id => 'Muestra revisada'],
        ])->assertOk();
        $this->assertSame('2026-10-31 16:25:00', $procedimiento->fresh()->fecha->toDateTimeString());

        $this->put(route('resultados.update', $procedimiento), [
            'observacion' => 'Corrección documentada',
            'resultados' => [$this->parametro->id => 'Positivo'],
        ])->assertRedirect();
        $this->assertSame('2026-10-31 16:25:00', $procedimiento->fresh()->fecha->toDateTimeString());
    }

    public function test_una_fecha_invalida_o_un_duplicado_no_alteran_el_procedimiento(): void
    {
        foreach (['web', 'api'] as $canal) {
            $procedimiento = $this->procedimiento(['fecha' => '2026-10-31 16:25:00'], true);
            $antes = $procedimiento->fresh()->getAttributes();
            $url = $canal === 'web' ? route('resultados.store', $procedimiento) : "/api/resultados/{$procedimiento->id}";
            $this->postJson($url, [
                'fecha_procedimiento' => 'invalida',
                'resultados' => [$this->parametro->id => 'Positivo'],
            ])->assertUnprocessable()->assertJsonValidationErrors('fecha_procedimiento');
            $this->postJson($url, [
                'fecha_procedimiento' => '2026-11-28T09:00',
                'resultados' => [$this->parametro->id => 'Positivo'],
            ])->assertUnprocessable()->assertJsonValidationErrors('resultados');
            $this->assertSame($antes, $procedimiento->fresh()->getAttributes());
            $this->assertSame('Negativo', $procedimiento->resultado()->sole()->resultado);
        }
    }

    public function test_un_envio_vacio_no_fija_la_fecha_ni_finaliza_el_procedimiento(): void
    {
        $procedimiento = $this->procedimiento();
        $antes = $procedimiento->fresh()->getAttributes();
        $this->postJson(route('resultados.store', $procedimiento), [
            'fecha_procedimiento' => '2026-10-31T16:25',
            'resultados' => [$this->parametro->id => ''],
        ])->assertOk();
        $this->assertSame($antes, $procedimiento->fresh()->getAttributes());
        $this->assertDatabaseCount('resultados', 0);
    }

    public function test_el_reporte_toma_la_fecha_mayor_y_la_imprime_una_sola_vez(): void
    {
        $this->procedimiento(['fecha' => '2026-10-31 23:55:00'], true);
        $this->procedimiento(['fecha' => '2026-11-01 06:10:00'], true);
        $this->procedimiento(['fecha' => '2026-10-31 18:00:00'], true);
        $this->procedimiento(['fecha' => '2026-11-28 10:00:00']);

        $response = $this->get(route('resultados.reporte_orden', $this->orden))->assertOk();
        $reporte = $response->viewData('reporte');
        $this->assertSame('01-11-2026 06:10', $reporte['fecha_reporte']);
        foreach ([false, true] as $pdf) {
            $html = view('resultados.reporte', ['reporte' => $reporte, 'enPdf' => $pdf])->render();
            $this->assertSame(1, substr_count($html, 'Fecha del reporte'));
            $this->assertSame(1, substr_count($html, '01-11-2026 06:10'));
            $this->assertStringNotContainsString('31-10-2026 23:55', $html);
            $this->assertStringNotContainsString('31-10-2026 18:00', $html);
            $this->assertStringNotContainsString('Emitido', $html);
            $this->assertStringNotContainsString('Validado', $html);
            $this->assertStringNotContainsString('Fecha de atención', $html);
        }
    }

    public function test_la_historia_usa_solo_la_fecha_maxima_de_los_procedimientos_seleccionados(): void
    {
        $primero = $this->procedimiento(['fecha' => '2026-10-31 23:55:00'], true);
        $otraOrden = Orden::create([
            'sede_id' => $this->sede->id, 'numero' => 'FECHA-2',
            'paciente_id' => $this->orden->paciente_id, 'total' => 0, 'user_id' => $this->user->id,
        ]);
        $segundo = $this->procedimiento(['fecha' => '2026-11-01 06:10:00', 'orden_id' => $otraOrden->id], true);
        $this->procedimiento(['fecha' => '2026-11-28 09:00:00'], true);
        $this->post(route('resultados.historia_show', $this->orden->paciente), [
            'procedimientos' => [$primero->id, $segundo->id],
        ])->assertOk()->assertViewHas('reporte', fn ($reporte) => $reporte['fecha_reporte'] === '01-11-2026 06:10');
        $this->get(route('resultados.show', $primero))->assertOk()
            ->assertViewHas('reporte', fn ($reporte) => $reporte['fecha_reporte'] === '31-10-2026 23:55');
    }

    public function test_descargar_reimprimir_o_cambiar_estado_conserva_fecha_y_codigo(): void
    {
        $procedimiento = $this->procedimiento(['fecha' => '2026-10-31 16:25:00'], true);
        $servicio = app(ConstruirReporteResultados::class);
        $original = $servicio->paraOrden($this->orden);
        $actualizadoEn = $procedimiento->fresh()->updated_at->toDateTimeString();
        foreach ([1, 3] as $dias) {
            $this->travel($dias)->days();
            $this->get(route('resultados.reporte_pdf', $this->orden))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertSame($actualizadoEn, $procedimiento->fresh()->updated_at->toDateTimeString());
            $this->assertNotNull($procedimiento->fresh()->resultados_pdf_descargado_at);
            $this->assertSame($original['codigo_verificacion'], $servicio->paraOrden($this->orden)['codigo_verificacion']);
            $this->get(route('resultados.reporte_orden', $this->orden))->assertOk()
                ->assertViewHas('reporte', fn ($reporte) => $reporte['fecha_reporte'] === $original['fecha_reporte']);
        }

        $this->patch(route('procedimientos.observaciones', $procedimiento), [
            'estado' => Estado::ENTREGADO->value, 'observacion' => 'Resultado entregado',
        ])->assertRedirect();
        $this->assertSame('2026-10-31 16:25:00', $procedimiento->fresh()->fecha->toDateTimeString());
        $this->assertSame($original['codigo_verificacion'], $servicio->paraOrden($this->orden)['codigo_verificacion']);
    }
}
