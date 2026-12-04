<?php

use App\Models\Persona;
use App\Models\User;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TipoDocumentoSeeder;

beforeEach(function () {
    $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, RolesYPermisosSeeder::class]);
    $this->usuarioBusqueda = User::factory()->create();
    $this->usuarioBusqueda->assignRole('admin');
    $this->actingAs($this->usuarioBusqueda);
});

function pacienteParaBusqueda(array $datos = []): Persona
{
    return Persona::factory()->create(array_replace([
        'primer_nombre' => 'Biviana', 'segundo_nombre' => 'María',
        'primer_apellido' => 'Pérez', 'segundo_apellido' => 'Gómez',
    ], $datos));
}

it('abre los campos sin listar pacientes hasta que se ingrese un criterio', function () {
    $paciente = pacienteParaBusqueda();
    $this->get(route('search'))->assertOk()->assertSee('Búsqueda avanzada')
        ->assertSee('name="primer_nombre"', false)->assertSee('name="document_number"', false)
        ->assertDontSee($paciente->numero_documento)->assertViewHas('results', null);
    $this->get(route('search', ['avanzada' => 1]))->assertOk()
        ->assertSee('Ingrese al menos un campo')->assertViewHas('results', null);
});

it('busca independientemente por cada campo y por contactos relacionados', function (string $campo, string $valor) {
    $paciente = pacienteParaBusqueda(['numero_documento' => 'AB1234567']);
    $paciente->email()->create(['email' => 'biviana@example.test']);
    $paciente->telefonos()->create(['numero' => '+57 (300) 123-4567']);
    $paciente->direccion()->create(['direccion' => 'Calle 85 # 12-34']);
    pacienteParaBusqueda([
        'primer_nombre' => 'Roberto', 'segundo_nombre' => 'Andrés',
        'primer_apellido' => 'Torres', 'segundo_apellido' => 'Díaz',
    ]);
    $respuesta = $this->get(route('search', ['avanzada' => 1, $campo => $valor]))->assertOk();
    expect($respuesta->viewData('results')->pluck('id')->all())->toBe([$paciente->id]);
})->with([
    ['name', 'biviana perez'],
    ['primer_nombre', 'BIVIANA'],
    ['segundo_nombre', 'maria'],
    ['primer_apellido', 'perez'],
    ['segundo_apellido', 'gomez'],
    ['document_number', 'ab123'],
    ['email', 'BIVIANA@EXAMPLE'],
    ['phone', '300 123-4567'],
    ['address', 'calle 85'],
]);

it('exige todos los filtros y respeta la posición del nombre o apellido', function () {
    $paciente = pacienteParaBusqueda(['numero_documento' => '80000111']);
    pacienteParaBusqueda(['numero_documento' => '90000222', 'primer_apellido' => 'Torres']);
    $respuesta = $this->get(route('search', [
        'primer_nombre' => 'viivana', 'primer_apellido' => 'perez', 'document_number' => '80000',
    ]))->assertOk();
    expect($respuesta->viewData('results')->pluck('id')->all())->toBe([$paciente->id]);
    $this->get(route('search', ['segundo_nombre' => 'biviana', 'modo' => 'literal']))
        ->assertOk()->assertSee('No se encontraron pacientes con estos criterios.');
    $this->get(route('search', ['primer_nombre' => 'viivana', 'document_number' => '99999']))
        ->assertOk()->assertSee('0 pacientes encontrados');
});

it('ordena coincidencias literales antes de nombres similares y permite desactivar la aproximación', function () {
    $similar = pacienteParaBusqueda(['primer_nombre' => 'Viivana']);
    $exacto = pacienteParaBusqueda(['primer_nombre' => 'Biviana']);
    pacienteParaBusqueda()->delete();
    $respuesta = $this->get(route('search', ['name' => 'Biviana']))->assertOk()->assertSee('Nombre similar');
    expect($respuesta->viewData('results')->pluck('id')->all())->toBe([$exacto->id, $similar->id]);
    $respuesta = $this->get(route('search', ['name' => 'Biviana', 'modo' => 'literal']))->assertOk();
    expect($respuesta->viewData('results')->pluck('id')->all())->toBe([$exacto->id]);
});

it('encuentra nombres cercanos desde la búsqueda general cuando no hay coincidencia literal', function () {
    $paciente = pacienteParaBusqueda();
    $respuesta = $this->post(route('search'), ['search' => 'Viivana'])->assertOk()
        ->assertSee('value="Viivana"', false)->assertSee('Nombre similar');
    expect($respuesta->viewData('results')->pluck('id')->all())->toBe([$paciente->id]);
});

it('conserva filtros y orden de relevancia al cambiar de página', function () {
    Persona::factory()->count(26)->create([
        'primer_nombre' => 'Viivana', 'segundo_nombre' => null,
        'primer_apellido' => 'Pérez', 'segundo_apellido' => null,
    ]);
    $exacto = pacienteParaBusqueda();
    $respuesta = $this->get(route('search', ['name' => 'Biviana', 'primer_apellido' => 'perez']))->assertOk();
    $resultados = $respuesta->viewData('results');
    expect($resultados->total())->toBe(27)->and($resultados->first()->id)->toBe($exacto->id);
    $siguiente = $resultados->nextPageUrl();
    $this->get($siguiente)->assertOk()->assertSee('value="Biviana"', false)
        ->assertSee('value="perez"', false)->assertSee('Mostrando 26–27 de 27');
});

it('no usa comodines como criterios abiertos ni aproxima documentos', function () {
    pacienteParaBusqueda(['numero_documento' => '80000111']);
    foreach ([['document_number' => '80000112'], ['email' => '%'], ['address' => '_']] as $filtro) {
        $this->get(route('search', $filtro))->assertOk()->assertSee('0 pacientes encontrados');
    }
});

it('valida los filtros antes de consultar', function (array $filtro, string $campo) {
    $this->getJson(route('search', $filtro))->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    [['name' => ['Biviana']], 'name'],
    [['name' => str_repeat('A', 101)], 'name'],
    [['name' => '%'], 'name'],
    [['phone' => '---'], 'phone'],
    [['modo' => 'desconocido'], 'modo'],
    [['page' => 0], 'page'],
]);

it('requiere permiso de consultar pacientes', function () {
    $this->usuarioBusqueda->syncRoles(['contable']);
    $this->get(route('search', ['name' => 'Biviana']))->assertForbidden();
});
