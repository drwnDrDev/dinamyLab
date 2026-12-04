<?php

namespace Tests\Feature;

use App\Models\AfiliacionSalud;
use App\Models\Municipio;
use App\Models\Persona;
use App\Models\TipoAfiliacion;
use App\Models\TipoDocumento;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\SexoSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonaInlineUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PaisSeeder::class);
        $this->seed(TipoDocumentoSeeder::class);
        $this->seed(SexoSeeder::class);
        $this->seed(RolesYPermisosSeeder::class);
    }

    public function test_ficha_muestra_edicion_individual_y_la_historia_solo_como_descarga(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $persona = Persona::factory()->create();
        TipoAfiliacion::create(['codigo' => '12', 'nombre' => 'Particular']);

        $this->actingAs($admin)
            ->get(route('personas.show', $persona))
            ->assertOk()
            ->assertSee(route('personas.campo.update', [$persona, 'primer_nombre']), false)
            ->assertSee(route('personas.campo.update', [$persona, 'numero_documento']), false)
            ->assertSee(route('resultados.historia', $persona), false)
            ->assertSee('Particular')
            ->assertSee('Seleccionar y descargar historia clínica');
    }

    public function test_actualiza_por_separado_datos_personales_contacto_y_afiliacion(): void
    {
        $prestador = User::factory()->create();
        $prestador->assignRole('prestador');
        $persona = Persona::factory()->create([
            'primer_nombre' => 'Nombre anterior',
            'sexo' => 'F',
        ]);
        $telefono = $persona->telefonos()->create(['numero' => '3001112233']);
        $municipio = Municipio::create([
            'departamento' => 'Cundinamarca',
            'codigo_departamento' => '25',
            'municipio' => 'Municipio de prueba',
            'codigo_municipio' => '001',
        ]);
        TipoAfiliacion::create(['codigo' => '01', 'nombre' => 'Contributivo']);
        TipoAfiliacion::create(['codigo' => '12', 'nombre' => 'Particular']);
        AfiliacionSalud::create([
            'persona_id' => $persona->id,
            'eps' => 'EPS anterior',
            'tipo_afiliacion' => '01',
        ]);

        $this->actingAs($prestador);
        $this->patch(route('personas.campo.update', [$persona, 'primer_nombre']), ['primer_nombre' => 'Nombre actualizado'])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'sexo']), ['sexo' => 'm'])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.telefonos.update', [$persona, $telefono]), ['telefono' => '3007654321'])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'municipio_id']), ['municipio_id' => $municipio->id])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'direccion']), ['direccion' => 'Dirección actualizada'])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'eps']), ['eps' => 'EPS actualizada'])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'tipo_afiliacion']), ['tipo_afiliacion' => '12'])
            ->assertRedirect(route('personas.show', $persona));

        $this->assertSame('Nombre actualizado', $persona->fresh()->primer_nombre);
        $this->assertSame('M', $persona->fresh()->sexo);
        $this->assertDatabaseHas('telefonos', ['id' => $telefono->id, 'numero' => '3007654321']);
        $this->assertDatabaseHas('direcciones', [
            'direccionable_type' => Persona::class,
            'direccionable_id' => $persona->id,
            'municipio_id' => $municipio->id,
            'direccion' => 'Dirección actualizada',
        ]);
        $this->assertDatabaseHas('afiliaciones_salud', [
            'persona_id' => $persona->id,
            'eps' => 'EPS actualizada',
            'tipo_afiliacion' => '12',
        ]);
    }

    public function test_solo_administracion_puede_cambiar_tipo_y_numero_de_documento(): void
    {
        $prestador = User::factory()->create();
        $prestador->assignRole('prestador');
        $documentoExtranjero = TipoDocumento::where('cod_rips', 'CE')->firstOrFail();
        $cedula = TipoDocumento::where('cod_rips', 'CC')->firstOrFail();
        $persona = Persona::factory()->create([
            'tipo_documento_id' => $documentoExtranjero->id,
            'numero_documento' => 'ABC123',
        ]);

        $this->actingAs($prestador)
            ->patch(route('personas.campo.update', [$persona, 'numero_documento']), ['numero_documento' => '12345678'])
            ->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)
            ->patch(route('personas.campo.update', [$persona, 'tipo_documento_id']), ['tipo_documento_id' => $cedula->id])
            ->assertRedirect(route('personas.show', $persona));
        $this->patch(route('personas.campo.update', [$persona, 'numero_documento']), ['numero_documento' => 'ABC'])
            ->assertSessionHasErrors('numero_documento');
        $this->patch(route('personas.campo.update', [$persona, 'numero_documento']), ['numero_documento' => '12345678'])
            ->assertRedirect(route('personas.show', $persona));

        $this->assertSame($cedula->id, $persona->fresh()->tipo_documento_id);
        $this->assertSame('12345678', $persona->fresh()->numero_documento);
    }
}
