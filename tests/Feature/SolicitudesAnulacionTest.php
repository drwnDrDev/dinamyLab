<?php

namespace Tests\Feature;

use App\Estado;
use App\Models\Empleado;
use App\Models\EventoActividad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Sede;
use App\Models\SolicitudAnulacion;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SolicitudesAnulacionTest extends TestCase
{
    use RefreshDatabase;

    private User $prestador;

    private User $admin;

    private Sede $sede;

    private Procedimiento $procedimiento;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
        $this->sede = Sede::factory()->create();
        $this->prestador = $this->usuario('prestador');
        $this->admin = $this->usuario('admin');
        $this->procedimiento = $this->crearProcedimiento($this->sede);
        Parametro::create([
            'examen_id' => $this->procedimiento->examen_id, 'nombre' => 'Valor', 'slug' => 'valor',
            'posicion' => 1, 'tipo_dato' => 'number',
        ]);
        session(['sede' => $this->sede]);
    }

    public function test_el_prestador_no_ve_ni_puede_solicitar_anulaciones(): void
    {
        $this->actingAs($this->prestador)->get(route('procedimientos'))->assertOk()
            ->assertDontSee('Solicitar anulación')->assertDontSee(route('anulaciones.index'), false);
        $this->get(route('resultados.create', $this->procedimiento))->assertOk()->assertDontSee('Solicitar anulación');
        $this->get(route('examenes.lote', $this->procedimiento->examen))->assertOk()
            ->assertViewHas('muestras', fn ($muestras) => ! array_key_exists('url_anulacion', $muestras[0]));
        $this->get(route('anulaciones.index'))->assertForbidden();

        $url = "/procedimientos/{$this->procedimiento->id}/solicitar-anulacion";
        $this->get($url)->assertNotFound();
        $this->postJson($url, ['motivo' => 'Muestra insuficiente'])->assertNotFound();
        $this->assertDatabaseCount('solicitudes_anulacion', 0);
        $this->assertSame(Estado::PROCESO->value, $this->procedimiento->fresh()->estado);
    }

    public function test_administracion_conserva_el_acceso_a_solicitudes_historicas(): void
    {
        $this->crearSolicitudHistorica();
        $this->actingAs($this->admin)->get(route('anulaciones.index'))->assertOk()
            ->assertSee('Muestra insuficiente')->assertSee('Aprobar y anular examen');
        foreach (['prestador', 'agente', 'contable'] as $rol) {
            $this->actingAs($this->usuario($rol))->get(route('anulaciones.index'))->assertForbidden();
        }
    }

    public function test_solo_administracion_puede_aprobar_y_no_se_puede_resolver_dos_veces(): void
    {
        $this->crearSolicitudHistorica();
        $solicitud = SolicitudAnulacion::sole();
        $url = route('anulaciones.resolver', $solicitud);
        $this->actingAs($this->prestador)->patchJson($url, ['decision' => 'aprobar'])->assertForbidden();
        $this->assertSame(Estado::PROCESO->value, $this->procedimiento->fresh()->estado);

        $this->actingAs($this->admin)->patch($url, ['decision' => 'aprobar'])
            ->assertRedirect(route('anulaciones.index'));
        $this->assertSame(Estado::ANULADO->value, $this->procedimiento->fresh()->estado);
        $this->assertNotNull($this->procedimiento->orden->fresh()->terminada);
        $this->assertSame('aprobada', $solicitud->fresh()->estado);
        $this->assertEquals($this->admin->id, $solicitud->fresh()->resuelta_por_id);
        $this->assertNotNull($solicitud->fresh()->resuelta_at);
        $this->assertDatabaseCount('resultados', 0);
        $this->assertSame(1, EventoActividad::where('evento', 'procedimiento.anulacion_aprobada')->count());
        $this->patchJson($url, ['decision' => 'rechazar', 'respuesta' => 'Segunda decisión'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame('aprobada', $solicitud->fresh()->estado);
    }

    public function test_rechazar_una_solicitud_historica_exige_respuesta_y_mantiene_el_estado(): void
    {
        $this->crearSolicitudHistorica();
        $solicitud = SolicitudAnulacion::sole();
        $antes = $this->procedimiento->fresh()->getAttributes();
        $this->actingAs($this->admin)->patchJson(route('anulaciones.resolver', $solicitud), ['decision' => 'rechazar'])
            ->assertUnprocessable()->assertJsonValidationErrors('respuesta');
        $this->patch(route('anulaciones.resolver', $solicitud), ['decision' => 'rechazar', 'respuesta' => 'Debe recolectarse otra muestra'])
            ->assertRedirect(route('anulaciones.index'));
        $this->assertSame('rechazada', $solicitud->fresh()->estado);
        $this->assertSame($antes, $this->procedimiento->fresh()->getAttributes());
    }

    public function test_no_aprueba_si_el_examen_termino_despues_de_solicitar_la_anulacion(): void
    {
        $this->crearSolicitudHistorica();
        $solicitud = SolicitudAnulacion::sole();
        $this->procedimiento->resultado()->create([
            'parametro_id' => $this->procedimiento->examen->parametros()->first()->id, 'posicion' => 1, 'resultado' => '12',
        ]);
        $this->procedimiento->update(['estado' => Estado::TERMINADO->value]);
        $this->actingAs($this->admin)->patchJson(route('anulaciones.resolver', $solicitud), ['decision' => 'aprobar'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame(Estado::TERMINADO->value, $this->procedimiento->fresh()->estado);
        $this->assertSame('pendiente', $solicitud->fresh()->estado);
        $this->assertDatabaseHas('resultados', ['procedimiento_id' => $this->procedimiento->id, 'resultado' => '12']);
        $this->assertSame(0, EventoActividad::where('evento', 'procedimiento.anulacion_aprobada')->count());
    }

    public function test_el_prestador_no_puede_anular_directamente_ni_reabrir_un_examen_anulado(): void
    {
        $this->actingAs($this->prestador)->patchJson(route('procedimientos.observaciones', $this->procedimiento), [
            'estado' => Estado::ANULADO->value, 'observacion' => 'Anulación directa',
        ])->assertForbidden();
        $this->assertSame(Estado::PROCESO->value, $this->procedimiento->fresh()->estado);
        $this->crearSolicitudHistorica();
        $this->actingAs($this->admin)->patch(route('anulaciones.resolver', SolicitudAnulacion::sole()), ['decision' => 'aprobar'])->assertRedirect();
        $this->actingAs($this->prestador)->patchJson(route('procedimientos.observaciones', $this->procedimiento), [
            'estado' => Estado::PROCESO->value, 'observacion' => 'Reabrir',
        ])->assertForbidden();
        $this->assertSame(Estado::ANULADO->value, $this->procedimiento->fresh()->estado);
    }

    private function crearSolicitudHistorica(): void
    {
        $this->procedimiento->solicitudesAnulacion()->create([
            'sede_id' => $this->sede->id,
            'solicitante_id' => $this->prestador->id,
            'motivo' => 'Muestra insuficiente',
            'estado' => 'pendiente',
        ]);
    }

    private function usuario(string $rol): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($rol);
        Empleado::factory()->create(['user_id' => $user->id, 'empresa_id' => $this->sede->empresa_id, 'tipo_documento_id' => 1])
            ->sedes()->attach($this->sede->id);

        return $user;
    }

    private function crearProcedimiento(Sede $sede): Procedimiento
    {
        $orden = Orden::create([
            'sede_id' => $sede->id, 'numero' => fake()->unique()->numerify('ANUL-######'),
            'paciente_id' => Persona::factory()->create()->id, 'total' => 100, 'user_id' => $this->prestador->id,
        ]);

        return Procedimiento::create([
            'orden_id' => $orden->id, 'examen_id' => Examen::factory()->create()->id, 'sede_id' => $sede->id,
            'fecha' => now(), 'diagnostico_principal' => 'Z017', 'codigo_finalidad' => '14',
            'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01', 'estado' => Estado::PROCESO->value,
        ]);
    }
}
