<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Persona;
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

class RipsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PaisSeeder::class);
        $this->seed(TipoDocumentoSeeder::class);
        $this->seed(TestDataSeeder::class);
        $this->seed(RolesYPermisosSeeder::class);
    }

    public function test_exporta_el_json_rips_completo_con_sexo_normalizado_e_identificacion_configurada(): void
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('admin');
        $sede = Sede::factory()->create();
        $sede->empresa->update(['nit' => '9000000001-1']);
        $tipoDocumentoId = TipoDocumento::idPorCodigoRips('CC');
        $empleado = Empleado::factory()->create([
            'empresa_id' => $sede->empresa_id,
            'tipo_documento_id' => $tipoDocumentoId,
            'numero_documento' => '9000000002',
        ]);
        $empleado->sedes()->attach($sede->id);

        $casos = ['M' => 'H', 'F' => 'M', 'I' => 'I'];
        $documentosSinteticos = ['M' => '9000000011', 'F' => '9000000012', 'I' => '9000000013'];
        $usuariosEsperados = [];
        foreach ($casos as $sexo => $codigoRipsEsperado) {
            $paciente = Persona::factory()->create([
                'tipo_documento_id' => $tipoDocumentoId,
                'numero_documento' => $documentosSinteticos[$sexo],
                'sexo' => $sexo,
            ]);
            $examen = Examen::factory()->create();
            $orden = Orden::create([
                'sede_id' => $sede->id,
                'paciente_id' => $paciente->id,
                'user_id' => $usuario->id,
                'numero' => 'RIPS-'.$sexo,
                'total' => 0,
            ]);
            $orden->procedimientos()->create([
                'empleado_id' => $empleado->id,
                'examen_id' => $examen->id,
                'sede_id' => $sede->id,
                'fecha' => '2026-11-10 12:00:00',
                'estado' => 'terminado',
                'diagnostico_principal' => 'Z017',
                'codigo_finalidad' => '15',
                'codigo_modalidad' => '01',
                'codigo_via_ingreso' => '01',
            ]);
            $usuariosEsperados[] = [
                'tipoDocumentoIdentificacion' => 'CC',
                'numDocumentoIdentificacion' => $documentosSinteticos[$sexo],
                'tipoUsuario' => '04',
                'fechaNacimiento' => $paciente->fecha_nacimiento->format('Y-m-d'),
                'codSexo' => $codigoRipsEsperado,
                'codPaisResidencia' => '170',
                'codMunicipioResidencia' => '11001',
                'codZonaTerritorialResidencia' => '01',
                'incapacidad' => 'NO',
                'codPaisOrigen' => '170',
                'consecutivo' => count($usuariosEsperados) + 1,
                'servicios' => [
                    'procedimientos' => [[
                        'codPrestador' => $sede->codigo_prestador,
                        'fechaInicioAtencion' => '2026-11-10 12:00',
                        'idMIPRES' => '',
                        'numAutorizacion' => null,
                        'codProcedimiento' => $examen->cup,
                        'viaIngresoServicioSalud' => '01',
                        'modalidadGrupoServicioTecSal' => '01',
                        'grupoServicios' => '07',
                        'codServicio' => 706,
                        'finalidadTecnologiaSalud' => '15',
                        'tipoDocumentoIdentificacion' => 'CC',
                        'numDocumentoIdentificacion' => '9000000002',
                        'codDiagnosticoPrincipal' => 'Z017',
                        'codDiagnosticoRelacionado' => null,
                        'codComplicacion' => null,
                        'vrServicio' => 0,
                        'conceptoRecaudo' => '05',
                        'valorPagoModerador' => 0,
                        'numFEVPagoModerador' => '',
                        'consecutivo' => 1,
                    ]],
                ],
            ];
        }

        $respuesta = $this->actingAs($usuario)->post(route('descargar.rips'), [
            'sede_id' => $sede->id,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-17',
        ]);

        $respuesta->assertOk()->assertHeader('content-type', 'application/json');
        $this->assertSame([
            'numDocumentoIdObligado' => '9000000001',
            'numFactura' => 'RIPS'.now('America/Bogota')->format('Y').'00000001',
            'tipoNota' => 'RS',
            'numNota' => date('Ym'),
            'usuarios' => $usuariosEsperados,
        ], $respuesta->json());
        $envio = RipsEnvio::sole();
        $this->assertSame($respuesta->json('numFactura'), $envio->numero_factura);
        $this->assertSame(3, $envio->procedimientos()->count());
        $respuesta->assertDownload('rips_'.$envio->numero_factura.'.json');
    }

    public function test_asigna_consecutivos_distintos_a_envios_de_distintas_sedes_en_el_mismo_instante(): void
    {
        $this->freezeTime();
        [$sede, $procedimiento] = $this->prepararEnvio();
        $primero = $this->postJson(route('descargar.rips'), $this->datosEnvio($sede))->assertOk();

        [$otraSede, $otroProcedimiento] = $this->prepararEnvio();
        $segundo = $this->postJson(route('descargar.rips'), $this->datosEnvio($otraSede))->assertOk();

        $prefijo = 'RIPS'.now('America/Bogota')->format('Y');
        $primero->assertJsonPath('numFactura', $prefijo.'00000001');
        $segundo->assertJsonPath('numFactura', $prefijo.'00000002');
        $this->assertNotSame($procedimiento->fresh()->rips_envio_id, $otroProcedimiento->fresh()->rips_envio_id);
        $this->assertDatabaseCount('rips_envios', 2);
    }

    public function test_normaliza_factura_manual_y_rechaza_su_reutilizacion_en_otra_sede(): void
    {
        [$sede] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede) + ['numero_factura' => '  fe123  '])
            ->assertOk()->assertJsonPath('numFactura', 'FE123')->assertDownload('rips_FE123.json');

        [$otraSede, $pendiente] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($otraSede) + ['numero_factura' => 'fe123'])
            ->assertUnprocessable()->assertJsonValidationErrors('numero_factura');

        $this->assertNull($pendiente->fresh()->rips_procesado_at);
        $this->assertNull($pendiente->fresh()->rips_envio_id);
        $this->assertDatabaseCount('rips_envios', 1);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 0]);
    }

    public function test_el_automatico_salta_numeros_reservados_manualmente(): void
    {
        $this->freezeTime();
        $prefijo = 'RIPS'.now('America/Bogota')->format('Y');
        [$sede] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede) + ['numero_factura' => $prefijo.'00000001'])
            ->assertOk();

        [$otraSede] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($otraSede))
            ->assertOk()->assertJsonPath('numFactura', $prefijo.'00000002');
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 2]);
    }

    public function test_repetir_descarga_no_genera_otro_envio_vacio_ni_consume_consecutivo(): void
    {
        [$sede, $procedimiento] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede))->assertOk();
        $envioId = $procedimiento->fresh()->rips_envio_id;
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede))
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_inicio');
        $this->assertSame($envioId, $procedimiento->fresh()->rips_envio_id);
        $this->assertDatabaseCount('rips_envios', 1);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 1]);
    }

    public function test_rechaza_formatos_invalidos_sin_marcar_procedimientos(): void
    {
        [$sede, $procedimiento] = $this->prepararEnvio();
        foreach (['FE 123', 'FE-123', 'FE/123', str_repeat('A', 21), ['123']] as $numero) {
            $this->postJson(route('descargar.rips'), $this->datosEnvio($sede) + ['numero_factura' => $numero])
                ->assertUnprocessable()->assertJsonValidationErrors('numero_factura');
        }
        $this->assertNull($procedimiento->fresh()->rips_procesado_at);
        $this->assertDatabaseCount('rips_envios', 0);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 0]);
    }

    public function test_revierte_numero_y_bloqueos_si_falla_la_generacion_del_json(): void
    {
        [$sede, $procedimiento] = $this->prepararEnvio();
        // Una fecha de nacimiento ausente provoca una falla al construir el JSON.
        $procedimiento->orden->paciente->update(['fecha_nacimiento' => null]);
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede))->assertServerError();

        $this->assertDatabaseCount('rips_envios', 0);
        $this->assertDatabaseHas('rips_consecutivos', ['ultimo' => 0]);
        $this->assertNull($procedimiento->fresh()->rips_envio_id);
        $this->assertNull($procedimiento->fresh()->rips_procesado_at);
    }

    public function test_no_exporta_un_lote_que_solo_contiene_anulados(): void
    {
        [$sede, $procedimiento] = $this->prepararEnvio();
        $procedimiento->update(['estado' => 'anulado']);
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede))
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_inicio');
        $this->assertDatabaseCount('rips_envios', 0);
        $this->assertNull($procedimiento->fresh()->rips_procesado_at);
    }

    public function test_la_base_de_datos_impide_insertar_facturas_duplicadas(): void
    {
        [$sede] = $this->prepararEnvio();
        $this->postJson(route('descargar.rips'), $this->datosEnvio($sede) + ['numero_factura' => 'FE999'])->assertOk();
        $envio = RipsEnvio::sole();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('rips_envios')->insert([
            'sede_id' => $sede->id,
            'numero_factura' => 'FE999',
            'fecha_inicio' => $envio->fecha_inicio->toDateString(),
            'fecha_fin' => $envio->fecha_fin->toDateString(),
        ]);
    }

    public function test_formulario_conserva_numero_y_fechas_cuando_se_rechaza_un_duplicado(): void
    {
        [$sede] = $this->prepararEnvio();
        $this->post(route('descargar.rips'), $this->datosEnvio($sede) + ['numero_factura' => 'FE123'])->assertOk();
        [$otraSede] = $this->prepararEnvio();
        $this->from(route('reportes'))->post(route('descargar.rips'), $this->datosEnvio($otraSede) + ['numero_factura' => 'FE123'])
            ->assertRedirect(route('reportes'))->assertSessionHasErrors('numero_factura');
        $this->get(route('reportes'))->assertOk()
            ->assertSee('value="FE123"', false)
            ->assertSee('value="2026-11-01"', false)
            ->assertSee('Este número de factura ya fue utilizado');
    }

    private function prepararEnvio(): array
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('admin');
        $this->actingAs($usuario);
        $sede = Sede::factory()->create();
        $empleado = Empleado::factory()->create([
            'empresa_id' => $sede->empresa_id,
            'tipo_documento_id' => TipoDocumento::idPorCodigoRips('CC'),
        ]);
        $orden = Orden::create([
            'sede_id' => $sede->id,
            'paciente_id' => Persona::factory()->create()->id,
            'user_id' => $usuario->id,
            'numero' => 'PRUEBA-RIPS',
            'total' => 0,
        ]);
        $procedimiento = $orden->procedimientos()->create([
            'empleado_id' => $empleado->id,
            'examen_id' => Examen::factory()->create()->id,
            'sede_id' => $sede->id,
            'fecha' => '2026-11-10 12:00:00',
            'estado' => 'terminado',
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '15',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
        ]);

        return [$sede, $procedimiento];
    }

    private function datosEnvio(Sede $sede): array
    {
        return ['sede_id' => $sede->id, 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-17'];
    }
}
