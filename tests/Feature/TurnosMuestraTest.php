<?php

namespace Tests\Feature;

use App\Estado;
use App\Jobs\RevertirEstadoProcedimientos;
use App\Models\Empleado;
use App\Models\EventoActividad;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Procedimiento;
use App\Models\Resultado;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TurnosMuestraTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Sede $sede;

    private Examen $examen;

    private Orden $orden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class, RolesYPermisosSeeder::class]);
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
        $this->orden = Orden::create([
            'sede_id' => $this->sede->id,
            'numero' => 'TURNO-1',
            'paciente_id' => Persona::factory()->create()->id,
            'total' => 0,
            'user_id' => $this->user->id,
        ]);
        $this->actingAs($this->user)->withSession(['sede' => $this->sede]);
    }

    private function crearProcedimiento(array $atributos = []): Procedimiento
    {
        $procedimiento = new Procedimiento;
        $procedimiento->forceFill([
            'orden_id' => $this->orden->id,
            'examen_id' => $this->examen->id,
            'sede_id' => $this->sede->id,
            'fecha' => now(),
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '14',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
            'estado' => Estado::PENDIENTE->value,
            ...$atributos,
        ])->save();

        return $procedimiento;
    }

    private function urlCola(array $parametros = []): string
    {
        return route('procedimientos', ['estado' => Estado::PENDIENTE->value, ...$parametros]);
    }

    private function priorizar(Procedimiento $procedimiento, bool $urgente = true): void
    {
        $this->patch(route('procedimientos.prioridad-muestra', $procedimiento), ['urgente' => $urgente])
            ->assertRedirect($this->urlCola());
    }

    public function test_la_cola_usa_el_registro_y_desempata_por_id_sin_cambiar_por_ediciones(): void
    {
        $nuevo = $this->crearProcedimiento(['created_at' => now()->subHour(), 'fecha' => now()->subDays(10)]);
        $primero = $this->crearProcedimiento(['created_at' => now()->subHours(2)]);
        $segundo = $this->crearProcedimiento(['created_at' => $primero->created_at]);
        $primero->update(['diagnostico_relacionado' => 'Z000']);

        $this->get($this->urlCola())->assertOk()
            ->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$primero->id, $segundo->id, $nuevo->id])
            ->assertSee('Iniciar toma')->assertSee('Urgente: al frente');
    }

    public function test_la_cola_excluye_otros_estados_eliminados_y_otras_sedes(): void
    {
        $pendiente = $this->crearProcedimiento();
        foreach ([Estado::MUESTRA, Estado::PROCESO, Estado::TERMINADO, Estado::ENTREGADO, Estado::ANULADO] as $estado) {
            $this->crearProcedimiento(['estado' => $estado->value]);
        }
        $this->crearProcedimiento()->delete();
        $this->crearProcedimiento(['sede_id' => Sede::factory()->create()->id]);

        $this->get($this->urlCola())->assertOk()
            ->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$pendiente->id]);
    }

    public function test_el_ultimo_movido_al_frente_queda_primero_y_puede_volver_a_fifo(): void
    {
        $normal = $this->crearProcedimiento();
        $urgente = $this->crearProcedimiento();
        $otroUrgente = $this->crearProcedimiento();
        $this->priorizar($urgente);
        $this->priorizar($otroUrgente);
        $this->get($this->urlCola())->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$otroUrgente->id, $urgente->id, $normal->id]);

        $this->priorizar($urgente);
        $this->get($this->urlCola())->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$urgente->id, $otroUrgente->id, $normal->id]);

        $this->priorizar($urgente, false);
        $this->get($this->urlCola())->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$otroUrgente->id, $normal->id, $urgente->id]);
        $this->assertSame(0, $urgente->fresh()->prioridad_muestra);
        $evento = EventoActividad::where('evento', 'procedimiento.prioridad_muestra_actualizada')->orderByDesc('id')->firstOrFail();
        $this->assertSame(['urgente' => false], $evento->detalles);
        $this->assertEquals($this->user->id, $evento->usuario_id);
    }

    public function test_la_busqueda_y_paginacion_conservan_la_posicion_real(): void
    {
        foreach (range(1, 26) as $i) {
            $this->crearProcedimiento();
        }
        $ultimo = $this->crearProcedimiento([
            'examen_id' => Examen::factory()->create(['nombre' => 'Examen buscado al final'])->id,
        ]);
        $this->get($this->urlCola(['page' => 2]))->assertOk()
            ->assertViewHas('procedimientos', fn ($cola) => $cola->first()->turno_muestra === 26 && $cola->last()->turno_muestra === 27);
        $this->get($this->urlCola(['busqueda' => 'Examen buscado al final']))->assertOk()
            ->assertViewHas('procedimientos', fn ($cola) => $cola->count() === 1 && $cola->first()->id === $ultimo->id && $cola->first()->turno_muestra === 27)
            ->assertDontSee('Iniciar toma');
    }

    public function test_atender_el_primero_lo_retira_de_la_cola_y_no_permite_atenderlo_dos_veces(): void
    {
        $primero = $this->crearProcedimiento();
        $segundo = $this->crearProcedimiento();
        $this->priorizar($primero);
        $this->patch(route('procedimientos.atender-muestra', $primero))
            ->assertRedirect(route('procedimientos.show', $primero));
        $this->assertSame(Estado::MUESTRA->value, $primero->fresh()->estado);
        $this->assertSame(0, $primero->fresh()->prioridad_muestra);
        $this->assertNull($this->orden->fresh()->terminada);
        $this->assertCount(1, $primero->observaciones);
        $this->get($this->urlCola())->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$segundo->id] && $cola->first()->turno_muestra === 1);

        $this->patch(route('procedimientos.atender-muestra', $primero))->assertConflict();
        $this->assertSame(Estado::PENDIENTE->value, $segundo->fresh()->estado);
        $this->assertSame(1, EventoActividad::where('evento', 'procedimiento.turno_muestra_atendido')->count());
    }

    public function test_una_cola_desactualizada_no_permite_saltarse_un_urgente(): void
    {
        $primero = $this->crearProcedimiento();
        $urgente = $this->crearProcedimiento();
        $this->priorizar($urgente);
        $this->patch(route('procedimientos.atender-muestra', $primero))->assertConflict();
        $this->assertSame(Estado::PENDIENTE->value, $primero->fresh()->estado);
        $this->patch(route('procedimientos.atender-muestra', $urgente))->assertRedirect();
    }

    public function test_no_se_pueden_priorizar_procedimientos_que_salieron_de_pendiente(): void
    {
        $procedimiento = $this->crearProcedimiento(['estado' => Estado::PROCESO->value]);
        $this->patch(route('procedimientos.prioridad-muestra', $procedimiento), ['urgente' => true])->assertConflict();
        $this->assertSame(0, $procedimiento->fresh()->prioridad_muestra);
        $procedimiento->delete();
        $this->patch(route('procedimientos.prioridad-muestra', $procedimiento), ['urgente' => true])->assertNotFound();
        $this->patch(route('procedimientos.atender-muestra', $procedimiento))->assertNotFound();
    }

    public function test_no_conserva_la_urgencia_al_cambiar_de_estado_por_el_formulario_existente(): void
    {
        $procedimiento = $this->crearProcedimiento();
        $this->priorizar($procedimiento);
        $this->patch(route('procedimientos.observaciones', $procedimiento), [
            'estado' => Estado::PROCESO->value,
            'observacion' => 'Muestra recibida',
        ])->assertRedirect();
        $this->assertSame(0, $procedimiento->fresh()->prioridad_muestra);
        $procedimiento->update(['estado' => Estado::PENDIENTE->value]);
        $this->assertSame(0, $procedimiento->fresh()->prioridad_muestra);
    }

    public function test_solo_los_usuarios_con_permiso_pueden_modificar_los_turnos(): void
    {
        $procedimiento = $this->crearProcedimiento();
        $this->user->syncRoles(['agente']);
        $this->get($this->urlCola())->assertOk()->assertDontSee('Urgente: al frente')->assertDontSee('Iniciar toma');
        $this->patch(route('procedimientos.prioridad-muestra', $procedimiento), ['urgente' => true])->assertForbidden();
        $this->patch(route('procedimientos.atender-muestra', $procedimiento))->assertForbidden();
    }

    public function test_el_job_limpia_la_urgencia_cuando_finaliza_un_procedimiento_con_resultados(): void
    {
        $procedimiento = $this->crearProcedimiento();
        $this->priorizar($procedimiento);
        $parametro = Parametro::create([
            'nombre' => 'Resultado', 'slug' => 'resultado-turno',
            'tipo_dato' => 'text', 'examen_id' => $this->examen->id,
        ]);
        Resultado::create([
            'procedimiento_id' => $procedimiento->id,
            'parametro_id' => $parametro->id,
            'resultado' => 'Negativo',
        ]);

        (new RevertirEstadoProcedimientos)->handle();

        $this->assertSame(Estado::TERMINADO->value, $procedimiento->fresh()->estado);
        $this->assertSame(0, $procedimiento->fresh()->prioridad_muestra);
        $this->assertNotNull($this->orden->fresh()->terminada);
    }

    public function test_no_se_pueden_modificar_turnos_de_otras_sedes_ni_sin_sede_autorizada(): void
    {
        $otraSede = Sede::factory()->create();
        $ajeno = $this->crearProcedimiento(['sede_id' => $otraSede->id]);
        $this->patch(route('procedimientos.prioridad-muestra', $ajeno), ['urgente' => true])->assertForbidden();
        $this->patch(route('procedimientos.atender-muestra', $ajeno))->assertForbidden();
        $this->withSession(['sede' => $otraSede]);
        $this->get($this->urlCola())->assertForbidden();
        $this->patch(route('procedimientos.prioridad-muestra', $ajeno), ['urgente' => true])->assertForbidden();
        $this->withSession(['sede' => null]);
        $propio = $this->crearProcedimiento();
        $this->get($this->urlCola())->assertForbidden();
        $this->patch(route('procedimientos.atender-muestra', $propio))->assertForbidden();
    }

    public function test_el_administrador_consulta_la_cola_de_la_sede_seleccionada(): void
    {
        $this->user->syncRoles(['admin']);
        $propio = $this->crearProcedimiento();
        $this->crearProcedimiento(['sede_id' => Sede::factory()->create()->id]);
        $this->get($this->urlCola())->assertOk()
            ->assertViewHas('procedimientos', fn ($cola) => $cola->modelKeys() === [$propio->id]);
        $this->priorizar($propio);
        $this->withSession(['sede' => null])->get($this->urlCola())->assertRedirect(route('dashboard'));
    }

    public function test_se_mantiene_la_lista_existente_de_procedimientos_en_proceso(): void
    {
        $this->crearProcedimiento();
        $enProceso = $this->crearProcedimiento(['estado' => Estado::PROCESO->value]);
        $this->get(route('procedimientos'))->assertOk()
            ->assertViewHas('pendientesMuestra', false)
            ->assertViewHas('procedimientos', fn ($lista) => $lista->modelKeys() === [$enProceso->id]);
        $this->get($this->urlCola(['estado' => 'invalido']))->assertSessionHasErrors('estado');
    }
}
