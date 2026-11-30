<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Persona;
use App\Models\Sede;
use App\Models\TipoDocumento;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'numFactura' => null,
            'tipoNota' => 'RS',
            'numNota' => date('Ym'),
            'usuarios' => $usuariosEsperados,
        ], $respuesta->json());
    }
}
