<?php

use App\Cargo;
use App\Estado;
use App\Models\Empleado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Resultado;
use App\Models\Sede;
use App\Models\User;
use App\Services\ConstruirReporteResultados;
use Database\Seeders\PaisSeeder;
use Database\Seeders\RolesYPermisosSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(PaisSeeder::class);
    $this->seed(TipoDocumentoSeeder::class);
    $this->seed(TestDataSeeder::class);
    $this->seed(RolesYPermisosSeeder::class);

    $this->user = User::factory()->create();
    $this->user->assignRole('prestador');
    $this->sede = Sede::factory()->create();
    $empleado = Empleado::factory()->create([
        'user_id' => $this->user->id,
        'empresa_id' => $this->sede->empresa_id,
        'tipo_documento_id' => 1,
    ]);
    $empleado->sedes()->attach($this->sede->id);
    $this->withSession(['sede' => $this->sede]);
});

function crearOrdenParaEdicion($test, Examen $examen, string $estado = 'en proceso'): Orden
{
    $orden = Orden::create([
        'sede_id' => $test->sede->id,
        'numero' => 872,
        'paciente_id' => Persona::factory()->create()->id,
        'user_id' => $test->user->id,
        'total' => $examen->valor,
    ]);
    $orden->examenes()->attach($examen->id, ['cantidad' => 1]);
    $orden->procedimientos()->create([
        'examen_id' => $examen->id,
        'fecha' => now(),
        'sede_id' => $test->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => $estado,
    ]);

    return $orden;
}

it('permite editar examenes y destinos, y agregar examenes y remisiones', function () {
    $examenExistente = Examen::factory()->create(['valor' => 100]);
    $examenNuevo = Examen::factory()->create(['valor' => 50]);
    $orden = crearOrdenParaEdicion($this, $examenExistente);
    $remision = $orden->remisiones()->create([
        'cup' => '890201',
        'nombre' => 'Consulta externa',
        'valor' => 25,
        'destino' => 'IPS anterior',
    ]);

    $this->actingAs($this->user)
        ->put(route('ordenes.update', $orden), [
            'examenes' => [$examenExistente->id => 1],
            'examenes_nuevos' => [['id' => $examenNuevo->id, 'cantidad' => 2]],
            'remisiones' => [$remision->id => [
                'id' => $remision->id,
                'destino' => 'IPS actualizada',
            ]],
            'nuevas_remisiones' => [[
                'cup' => '902210',
                'nombre' => 'Estudio remitido',
                'valor' => 30,
                'destino' => 'Nueva IPS',
            ]],
            'abono' => 0,
            'observaciones' => 'Orden actualizada',
        ])
        ->assertRedirect(route('ordenes.show', $orden));

    expect($orden->fresh()->total)->toBe('255.00');
    expect($orden->procedimientos()->count())->toBe(3);
    expect($remision->fresh()->destino)->toBe('IPS actualizada');
    expect($orden->remisiones()->count())->toBe(2);
});

it('recupera las selecciones nuevas en el menú compartido cuando falla la edición', function () {
    $examen = Examen::factory()->create(['valor' => 100]);
    $nuevo = Examen::factory()->create(['valor' => 50]);
    $orden = crearOrdenParaEdicion($this, $examen);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina', 'valor' => 25, 'destino' => 'IPS anterior',
    ]);
    $seleccion = [
        'cup' => '901101', 'nombre' => 'Baciloscopía', 'valor' => '30', 'destino' => 'IPS nueva',
    ];
    $this->actingAs($this->user)->from(route('ordenes.edit', $orden))
        ->put(route('ordenes.update', $orden), [
            'examenes' => [$examen->id => 1],
            'examenes_nuevos' => [4 => ['id' => $nuevo->id, 'cantidad' => 2]],
            'remisiones' => [$remision->id => ['id' => $remision->id, 'destino' => $remision->destino]],
            'nuevas_remisiones' => [6 => $seleccion],
            'abono' => 999999,
        ])->assertRedirect(route('ordenes.edit', $orden))->assertSessionHasErrors('abono');
    $respuesta = $this->get(route('ordenes.edit', $orden))->assertOk()
        ->assertDontSee('Agregar otra fila de examen')->assertDontSee('Agregar otra fila de remisión');

    $dom = new \DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
    $xpath = new \DOMXPath($dom);
    $menu = $xpath->query('//*[@id="react-agregar-items-orden"]')->item(0);
    $datos = json_decode($menu->getAttribute('data-datos'), true, flags: JSON_THROW_ON_ERROR);
    expect($datos['examenes_nuevos'])->toBe([['id' => $nuevo->id, 'cantidad' => 2]])
        ->and($datos['nuevas_remisiones'])->toBe([$seleccion])
        ->and($datos['examenes_existentes'][0]['id'])->toBe($examen->id)
        ->and($datos['remisiones_existentes'][0]['cup'])->toBe($remision->cup);
    // Los selectores tienen sus propios formularios; el guardado de la orden sigue separado.
    expect($xpath->query('//*[@id="react-agregar-items-orden"]/ancestor::form')->length)->toBe(0);
    foreach (['abono', 'observaciones'] as $campo) {
        expect($xpath->query('//*[@name="'.$campo.'"]')->item(0)->getAttribute('form'))->toBe('editar-orden');
    }
    expect($orden->procedimientos()->count())->toBe(1)
        ->and($orden->remisiones()->count())->toBe(1);
});

it('agrega desde edición una remisión del catálogo con la IPS, tarifa y precio elegidos', function () {
    $this->seed(\Database\Seeders\ValorRemisionSeeder::class);
    $examen = Examen::factory()->create(['valor' => 100]);
    $orden = crearOrdenParaEdicion($this, $examen);
    $tarifa = \App\Models\Remision::where('cup', '901101')->firstOrFail()->valores()->firstOrFail();
    $this->actingAs($this->user)->put(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 1],
        'nuevas_remisiones' => [['valor_remision_id' => $tarifa->id, 'valor' => 25000]],
    ])->assertRedirect(route('ordenes.show', $orden));

    $remision = $orden->remisiones()->sole();
    expect($remision->valor_remision_id)->toBe($tarifa->id)
        ->and($remision->ips_externa_id)->toBe($tarifa->ips_externa_id)
        ->and($remision->destino)->toBe($tarifa->ipsExterna->nombre)
        ->and($remision->valor)->toBe('25000.00')
        ->and($remision->valor_remitido)->toBe($tarifa->valor_remitido)
        ->and($orden->fresh()->total)->toBe('25100.00');
});

it('conserva la tarifa histórica al guardar y toma el costo correspondiente al cambiar de IPS', function () {
    $this->seed(\Database\Seeders\ValorRemisionSeeder::class);
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(['valor' => 100]));
    $tarifas = \App\Models\Remision::where('cup', '901101')->firstOrFail()->valores()->orderBy('id')->get();
    $tarifa = $tarifas[0];
    $remision = $orden->remisiones()->create(\App\Services\PrepararRemision::paraOrden(['valor_remision_id' => $tarifa->id, 'valor' => 21000]));
    $tarifa->update(['valor_remitido' => 12345]);

    $this->actingAs($this->user)->get(route('ordenes.edit', $orden))->assertOk()
        ->assertSee('IPS externa registrada')->assertDontSee('destino_sede_id');

    foreach ([$tarifa->ips_externa_id, $tarifas[1]->ips_externa_id] as $indice => $ipsId) {
        $this->put(route('ordenes.update', $orden), [
            'examenes' => $orden->examenes->mapWithKeys(fn ($examen) => [$examen->id => 1])->all(),
            'remisiones' => [['id' => $remision->id, 'ips_externa_id' => $ipsId]],
        ])->assertRedirect(route('ordenes.show', $orden));
        expect($remision->fresh()->valor)->toBe('21000.00');
        expect($remision->fresh()->valor_remitido)->toBe('10000.00');
        expect($remision->fresh()->valor_remision_id)->toBe($tarifas[$indice]->id);
    }
});

it('permite al administrador cambiar el número y el estado de una orden', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->put(route('ordenes.update', $orden), [
            'numero' => 'ADM-872',
            'estado_orden' => 'completada',
            'examenes' => [$examen->id => 1],
            'abono' => 0,
            'observaciones' => null,
        ])
        ->assertRedirect(route('ordenes.show', $orden));

    expect($orden->fresh()->numero)->toBe('ADM-872')
        ->and($orden->fresh()->terminada)->not->toBeNull();

    $this->put(route('ordenes.update', $orden), [
        'numero' => 'ADM-873',
        'estado_orden' => 'pendiente',
        'examenes' => [$examen->id => 1],
        'abono' => 0,
        'observaciones' => null,
    ])->assertRedirect(route('ordenes.show', $orden));

    expect($orden->fresh()->numero)->toBe('ADM-873')
        ->and($orden->fresh()->terminada)->toBeNull();
});

it('permite al administrador eliminar una orden desde el detalle', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('ordenes.show', $orden))
        ->assertOk()
        ->assertSee('Eliminar orden');

    $this->delete(route('ordenes.destroy', $orden))
        ->assertRedirect(route('ordenes'));
    $this->assertSoftDeleted($orden);
});

it('cuenta los procedimientos anulados como finalizados en el progreso de la orden', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::ANULADO->value);

    expect($orden->fresh()->terminada)->not->toBeNull();

    $this->actingAs($this->user)->get(route('ordenes.show', $orden))
        ->assertOk()
        ->assertSee('1 de 1 listos');
});

it('reserva al administrador la anulacion manual de un procedimiento', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::PROCESO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();

    $this->actingAs($this->user)
        ->patch(route('procedimientos.observaciones', $procedimiento), [
            'estado' => Estado::ANULADO->value,
            'observacion' => 'Procedimiento cancelado por el profesional',
        ])
        ->assertForbidden();

    expect($procedimiento->fresh()->estado)->toBe(Estado::PROCESO->value);

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin)
        ->patch(route('procedimientos.observaciones', $procedimiento), [
            'estado' => Estado::ANULADO->value,
            'observacion' => 'Anulacion aprobada por administracion',
        ])
        ->assertRedirect(route('procedimientos.show', $procedimiento));

    expect($procedimiento->fresh()->estado)->toBe(Estado::ANULADO->value)
        ->and($orden->fresh()->terminada)->not->toBeNull();
});

it('traslada los procedimientos pendientes a B y bloquea solo los exportados a RIPS', function () {
    $this->actingAs($this->user);
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $terminado = $orden->procedimientos()->firstOrFail();
    $terminado->update(['empleado_id' => $this->user->empleado->id]);
    $entregado = $orden->procedimientos()->create([
        'empleado_id' => $this->user->empleado->id,
        'examen_id' => Examen::factory()->create()->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::ENTREGADO->value,
    ]);
    $anulado = $orden->procedimientos()->create([
        'examen_id' => Examen::factory()->create()->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::ANULADO->value,
    ]);
    $pendiente = $orden->procedimientos()->create([
        'examen_id' => Examen::factory()->create()->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::PROCESO->value,
    ]);

    $response = $this->actingAs($this->user)->withSession(['sede' => $this->sede])
        ->post(route('descargar.rips'), [
            'sede_id' => $this->sede->id,
            'fecha_inicio' => now()->startOfMonth()->toDateString(),
            'fecha_fin' => now()->endOfMonth()->toDateString(),
        ])->assertOk();
    $servicios = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['usuarios'][0]['servicios']['procedimientos'];

    expect($servicios)->toHaveCount(2)
        ->and(collect($servicios)->pluck('codProcedimiento')->all())->toContain($entregado->examen->cup)
        ->and(collect($servicios)->pluck('codProcedimiento')->all())->not->toContain($anulado->examen->cup)
        ->and($terminado->fresh()->rips_procesado_at)->not->toBeNull()
        ->and($entregado->fresh()->rips_procesado_at)->not->toBeNull()
        ->and($anulado->fresh()->rips_procesado_at)->toBeNull();

    $envioId = $terminado->fresh()->rips_envio_id;
    expect($envioId)->not->toBeNull()
        ->and($terminado->fresh()->ripsEnvio->numero_factura)->toBe($response->json('numFactura'))
        ->and($entregado->fresh()->rips_envio_id)->toBe($envioId)
        ->and($anulado->fresh()->rips_envio_id)->toBeNull()
        ->and($pendiente->fresh()->rips_envio_id)->toBeNull();

    $copia = Orden::where('orden_origen_id', $orden->id)->firstOrFail();
    expect($copia->numero)->toBe('B-'.$orden->numero)
        ->and($copia->procedimientos)->toHaveCount(1)
        ->and($copia->procedimientos->first()->estado)->toBe(Estado::PROCESO->value)
        ->and($copia->procedimientos->first()->rips_envio_id)->toBeNull()
        ->and($copia->procedimientos->first()->examen_id)->toBe($pendiente->examen_id)
        ->and($copia->procedimientos->first()->id)->toBe($pendiente->id)
        ->and($orden->procedimientos()->whereKey($pendiente->id)->exists())->toBeFalse();

    $this->patch(route('procedimientos.observaciones', $terminado), [
        'estado' => Estado::ANULADO->value,
        'observacion' => 'Cambio posterior a exportación',
    ])->assertStatus(409);
    $this->delete(route('procedimientos.destroy', $entregado))->assertForbidden();
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin)->delete(route('procedimientos.destroy', $entregado))->assertStatus(409);
    expect($anulado->fresh()->bloqueadoPorRips())->toBeFalse();
    $this->delete(route('ordenes.destroy', $orden))->assertStatus(409);
    expect($orden->fresh())->not->toBeNull();
});

it('impide quitar un procedimiento terminado y conserva sus resultados', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();
    $parametro = Parametro::create([
        'nombre' => 'Hemoglobina',
        'slug' => 'hemoglobina',
        'tipo_dato' => 'number',
        'examen_id' => $examen->id,
    ]);
    $resultado = Resultado::create([
        'parametro_id' => $parametro->id,
        'procedimiento_id' => $procedimiento->id,
        'resultado' => '13.5',
    ]);

    $this->actingAs($this->user)
        ->from(route('ordenes.edit', $orden))
        ->put(route('ordenes.update', $orden), [
            'examenes' => [$examen->id => 0],
            'abono' => 0,
            'observaciones' => null,
        ])
        ->assertRedirect(route('ordenes.edit', $orden))
        ->assertSessionHasErrors(["examenes.{$examen->id}"]);

    expect($orden->procedimientos()->count())->toBe(1);
    expect($orden->examenes()->count())->toBe(1);
    expect($resultado->fresh())->not->toBeNull();
});

it('quita los exámenes sin terminar desde la edición de la orden', function (Estado $estado) {
    $examen = Examen::factory()->create(['valor' => 100]);
    $nuevo = Examen::factory()->create(['valor' => 50]);
    $orden = crearOrdenParaEdicion($this, $examen, $estado->value);
    $procedimiento = $orden->procedimientos()->sole();

    $this->actingAs($this->user)->put(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 0],
        'examenes_nuevos' => [['id' => $nuevo->id, 'cantidad' => 1]],
        'abono' => 0,
    ])->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();

    $this->assertSoftDeleted($procedimiento);
    expect($orden->examenes()->pluck('examenes.id')->all())->toBe([$nuevo->id])
        ->and($orden->procedimientos()->sole()->examen_id)->toBe($nuevo->id)
        ->and($orden->fresh()->total)->toBe('50.00');
})->with([Estado::PENDIENTE, Estado::MUESTRA, Estado::PROCESO]);

it('conserva procedimientos finalizados aunque no tengan resultados', function (Estado $estado) {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, $estado->value);
    $procedimiento = $orden->procedimientos()->sole();

    $this->actingAs($this->user)->putJson(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 0], 'abono' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors("examenes.{$examen->id}");

    $this->assertNotSoftDeleted($procedimiento);
    expect($orden->examenes()->sole()->pivot->cantidad)->toBe(1);

    $respuesta = $this->get(route('ordenes.edit', $orden))->assertOk();
    $dom = new \DOMDocument;
    @$dom->loadHTML($respuesta->getContent());
    $xpath = new \DOMXPath($dom);
    expect($xpath->query('//input[@name="examenes['.$examen->id.']"]')->item(0)->getAttribute('min'))->toBe('1');
})->with([Estado::TERMINADO, Estado::ENTREGADO]);

it('reduce la cantidad quitando solo el procedimiento sin terminar del mismo examen', function () {
    $examen = Examen::factory()->create(['valor' => 100]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $terminado = $orden->procedimientos()->sole();
    $pendiente = $terminado->replicate();
    $pendiente->estado = Estado::PROCESO->value;
    $pendiente->save();
    $orden->examenes()->updateExistingPivot($examen->id, ['cantidad' => 2]);

    $this->actingAs($this->user)->put(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 1], 'abono' => 0,
    ])->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();

    $this->assertNotSoftDeleted($terminado);
    $this->assertSoftDeleted($pendiente);
    expect($orden->procedimientos()->sole()->id)->toBe($terminado->id)
        ->and($orden->examenes()->sole()->pivot->cantidad)->toBe(1)
        ->and($orden->fresh()->total)->toBe('100.00');
});

it('muestra el reporte agrupado de una orden', function () {
    $examen = Examen::factory()->create();
    $this->sede->empresa->update([
        'razon_social' => 'Laboratorio Legal S.A.S.',
        'nombre_comercial' => 'Marca del Laboratorio',
    ]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $orden->remisiones()->create([
        'cup' => '902299',
        'nombre' => 'Examen externo reservado',
        'valor' => 25,
        'destino' => 'Laboratorio externo reservado',
    ]);
    expect(app(ConstruirReporteResultados::class)->paraOrden($orden))
        ->not->toHaveKey('remisiones');

    $procedimiento = $orden->procedimientos()->firstOrFail();
    $parametro = Parametro::create([
        'nombre' => 'Hemoglobina',
        'slug' => 'hemoglobina',
        'tipo_dato' => 'number',
        'examen_id' => $examen->id,
    ]);
    Resultado::create([
        'parametro_id' => $parametro->id,
        'procedimiento_id' => $procedimiento->id,
        'resultado' => '13.5',
    ]);

    $this->actingAs($this->user)
        ->get(route('resultados.reporte_orden', $orden))
        ->assertOk()
        ->assertSee("Resultados de orden {$orden->numero}")
        ->assertSee('Laboratorio Legal S.A.S.')
        ->assertDontSee('Marca del Laboratorio')
        ->assertSee($examen->nombre)
        ->assertSee('Hemoglobina')
        ->assertDontSee('Examen externo reservado')
        ->assertDontSee('Laboratorio externo reservado')
        ->assertDontSee('Exámenes remitidos')
        ->assertSee('13.5');
});

it('reutiliza el contenido del reporte para resultados individuales e historia', function () {
    $this->sede->empresa->update([
        'razon_social' => 'Razón Social Legal S.A.S.',
        'nombre_comercial' => 'Marca Comercial',
    ]);
    $examen = Examen::factory()->create(['nombre' => 'Examen individual']);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();
    $parametro = Parametro::create([
        'nombre' => 'Resultado individual',
        'slug' => 'resultado-individual',
        'tipo_dato' => 'number',
        'examen_id' => $examen->id,
    ]);
    Resultado::create([
        'parametro_id' => $parametro->id,
        'procedimiento_id' => $procedimiento->id,
        'resultado' => '13.5',
    ]);

    $examenAdicional = Examen::factory()->create(['nombre' => 'Examen histórico']);
    $ordenAdicional = Orden::create([
        'sede_id' => $this->sede->id,
        'numero' => 873,
        'paciente_id' => $orden->paciente_id,
        'user_id' => $this->user->id,
        'total' => $examenAdicional->valor,
    ]);
    $procedimientoAdicional = $ordenAdicional->procedimientos()->create([
        'examen_id' => $examenAdicional->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::ENTREGADO->value,
    ]);
    $parametroAdicional = Parametro::create([
        'nombre' => 'Resultado histórico',
        'slug' => 'resultado-historico',
        'tipo_dato' => 'number',
        'examen_id' => $examenAdicional->id,
    ]);
    Resultado::create([
        'parametro_id' => $parametroAdicional->id,
        'procedimiento_id' => $procedimientoAdicional->id,
        'resultado' => '21',
    ]);

    $this->actingAs($this->user)
        ->get(route('resultados.show', $procedimiento))
        ->assertOk()
        ->assertSee('Resultados de orden 872')
        ->assertSee('Razón Social Legal S.A.S.')
        ->assertDontSee('Marca Comercial')
        ->assertSee('Resultado individual')
        ->assertSee('13.5');

    $response = $this->actingAs($this->user)
        ->post(route('resultados.historia_show', $orden->paciente), [
            'procedimientos' => [$procedimientoAdicional->id, $procedimiento->id],
        ])
        ->assertOk()
        ->assertSee('Historia clínica')
        ->assertSee('Resultado individual')
        ->assertSee('13.5')
        ->assertSee('Resultado histórico')
        ->assertSee('Razón Social Legal S.A.S.')
        ->assertDontSee('Marca Comercial')
        ->assertSee('21')
        ->assertSee('Orden Nº 872')
        ->assertSee('Orden Nº 873')
        ->assertSee('page-break-before: always');

    expect(substr_count($response->getContent(), 'class="orden-seccion"'))->toBe(2);
    expect(strpos($response->getContent(), 'Examen individual'))
        ->toBeLessThan(strpos($response->getContent(), 'Examen histórico'));
});

it('genera un PDF con los resultados terminados de una orden', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();
    $parametro = Parametro::create([
        'nombre' => 'Hemoglobina',
        'slug' => 'hemoglobina',
        'tipo_dato' => 'number',
        'examen_id' => $examen->id,
    ]);
    Resultado::create([
        'parametro_id' => $parametro->id,
        'procedimiento_id' => $procedimiento->id,
        'resultado' => '13.5',
    ]);

    $response = $this->actingAs($this->user)
        ->get(route('resultados.reporte_pdf', $orden));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'attachment; filename="resultados-orden-872.pdf"');

    expect(substr($response->getContent(), 0, 5))->toBe('%PDF-');
    $this->assertDatabaseHas('eventos_actividad', [
        'evento' => 'resultados.descargados',
        'usuario_id' => $this->user->id,
        'recurso_id' => $orden->id,
        'sede_id' => $this->sede->id,
    ]);
});

it('muestra el registro médico con la cédula del empleado prestador de la empresa', function () {
    $this->user->empleado->update([
        'cargo' => Cargo::PRESTADOR->value,
        'numero_documento' => '12345678',
    ]);
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    Resultado::create([
        'parametro_id' => Parametro::create([
            'nombre' => 'Hemoglobina', 'slug' => 'hemoglobina', 'tipo_dato' => 'number', 'examen_id' => $examen->id,
        ])->id,
        'procedimiento_id' => $orden->procedimientos()->firstOrFail()->id,
        'resultado' => '13.5',
    ]);

    $this->actingAs($this->user)
        ->get(route('resultados.reporte_orden', $orden))
        ->assertOk()
        ->assertSee('RM 12345678')
        ->assertDontSee('Registro médico')
        ->assertDontSee('NIT ');
});

it('parte el nombre del laboratorio en dos líneas y muestra sede y REPS', function () {
    config(['instancias.cliente.titulo_profesional' => 'Dra.']);
    $this->sede->empresa->update(['razon_social' => 'LABORATORIO CLINICO CLAUDIA PATRICIA BUITRAGO HERNANDEZ']);
    $this->sede->update(['nombre' => 'Laboratorio', 'codigo_prestador' => '110010822701']);
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());

    $this->actingAs($this->user)
        ->get(route('resultados.reporte_orden', $orden))
        ->assertOk()
        ->assertSee('<div class="lab-tipo">Laboratorio clínico</div>', false)
        ->assertSee('<div class="lab-nombre">Dra. Claudia Patricia Buitrago Hernandez</div>', false)
        ->assertSeeInOrder(['Sede', 'Laboratorio', 'REPS 110010822701']);
});

it('usa una sola línea cuando la razón social no empieza por laboratorio clínico', function () {
    $this->sede->empresa->update(['razon_social' => 'Biotek S.A.S.']);
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());

    $this->actingAs($this->user)
        ->get(route('resultados.reporte_orden', $orden))
        ->assertOk()
        ->assertDontSee('class="lab-tipo"', false)
        ->assertSee('<div class="lab-nombre">Biotek S.A.S.</div>', false);
});

it('toma el registro médico del empleado con rol prestador si ningún cargo coincide', function () {
    $this->user->empleado->update(['cargo' => 'Bacteriologa', 'numero_documento' => '51934571']);
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::TERMINADO->value);

    expect(app(ConstruirReporteResultados::class)->paraOrden($orden)['laboratorio']['registro_medico'])
        ->toBe('51934571');
});

it('impide descargar un reporte desde una sede no autorizada', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $otraSede = Sede::factory()->create();
    $this->withSession(['sede' => $otraSede]);

    $this->actingAs($this->user)
        ->get(route('resultados.reporte_pdf', $orden))
        ->assertForbidden();
    $this->assertDatabaseMissing('eventos_actividad', ['evento' => 'resultados.descargados']);
});

it('deniega la descarga a usuarios sin permiso para ver resultados', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());
    $usuarioContable = User::factory()->create([
        'email' => Str::uuid().'@example.test',
    ]);
    $usuarioContable->assignRole('contable');

    $this->actingAs($usuarioContable)
        ->get(route('resultados.reporte_pdf', $orden))
        ->assertForbidden();
    $this->assertDatabaseMissing('eventos_actividad', ['evento' => 'resultados.descargados']);
});

it('conserva las columnas de resultados de texto y carga firmas y logos por nombre de archivo', function () {
    Storage::fake('public');
    $imagen = pngTransparente();
    $disco = Storage::disk('public');
    Storage::fake('local');
    Storage::disk('local')->put('firmas/profesional.png', $imagen);
    $disco->put('logos/laboratorio.png', $imagen);
    $this->sede->update(['logo' => 'laboratorio.png']);
    $empleado = $this->user->empleado;
    $empleado->update(['firma' => 'profesional.png']);
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();
    $procedimiento->update(['empleado_id' => $empleado->id]);
    foreach (['text' => 'Aspecto', 'textarea' => 'Comentario'] as $tipo => $nombre) {
        $parametro = Parametro::create([
            'nombre' => $nombre,
            'slug' => strtolower($nombre),
            'tipo_dato' => $tipo,
            'unidades' => 'unidad',
            'examen_id' => $examen->id,
        ]);
        Resultado::create([
            'parametro_id' => $parametro->id,
            'procedimiento_id' => $procedimiento->id,
            'resultado' => 'Transparente',
        ]);
    }

    $servicio = app(ConstruirReporteResultados::class);
    $reporte = $servicio->paraOrden($orden);
    $uri = 'data:image/png;base64,'.base64_encode($imagen);
    expect($reporte['laboratorio']['logo_src'])->toBe($uri);
    expect($reporte['firma']['src'])->toStartWith('data:image/png;base64,');
    expect($reporte['firma']['src'])->not->toBe($uri);
    expect($reporte['examenes'][0]['bacteriologo']['firma_src'])->toBeNull();
    expect($reporte['codigo_verificacion'])->toMatch('/^[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}$/');
    expect($reporte['examenes'][0]['grupos'][0]['parametros'][0]['tipo'])->toBe('valor');
    expect($reporte['examenes'][0]['grupos'][0]['parametros'][1]['tipo'])->toBe('texto');

    $this->actingAs($this->user)->get(route('resultados.show', $procedimiento))
        ->assertOk()->assertSee('col-unidades', false);

    $html = $this->actingAs($this->user)->get(route('resultados.show', $procedimiento))->getContent();
    expect(substr_count($html, 'class="pie-firma"'))->toBe(1);
    expect($html)->toContain($reporte['firma']['src']);
    expect($html)->toContain('Verificación');
    expect($html)->toContain($reporte['codigo_verificacion']);

    $empleado->update(['firma' => 'firmas/profesional.png']);
    expect($servicio->paraOrden($orden)['firma']['src'])->toStartWith('data:image/png;base64,');
});

it('renderiza la plantilla de ejemplo con la firma en el pie', function () {
    $html = view('resultados.reporte', ['enPdf' => false])->render();

    expect($html)->toContain('Verificación');
    expect($html)->toContain('A1B2-C3D4-E5F6');
    expect(substr_count($html, 'class="pie-firma"'))->toBe(1);
});

it('firma al cierre de cada grupo cuando hay varios profesionales', function () {
    Storage::fake('public');
    Storage::fake('local');
    Storage::disk('local')->put('firmas/uno.png', pngTransparente(80, 30));
    Storage::disk('local')->put('firmas/dos.png', pngTransparente(90, 30));

    $empleadoUno = $this->user->empleado;
    $empleadoUno->update(['firma' => 'uno.png']);

    $usuarioDos = User::factory()->create([
        'email' => Str::uuid().'@example.test',
    ]);
    $usuarioDos->assignRole('prestador');
    $empleadoDos = Empleado::factory()->create([
        'user_id' => $usuarioDos->id,
        'empresa_id' => $this->sede->empresa_id,
        'tipo_documento_id' => 1,
        'firma' => 'dos.png',
    ]);

    $examen = Examen::factory()->create();
    $parametro = Parametro::create([
        'nombre' => 'Glucosa',
        'slug' => 'glucosa',
        'tipo_dato' => 'text',
        'unidades' => 'mg/dL',
        'examen_id' => $examen->id,
    ]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $primero = $orden->procedimientos()->firstOrFail();
    $primero->update(['empleado_id' => $empleadoUno->id]);
    Resultado::create(['parametro_id' => $parametro->id, 'procedimiento_id' => $primero->id, 'resultado' => '100']);

    $segundo = $orden->procedimientos()->create([
        'examen_id' => $examen->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::TERMINADO->value,
        'empleado_id' => $empleadoUno->id,
    ]);
    Resultado::create(['parametro_id' => $parametro->id, 'procedimiento_id' => $segundo->id, 'resultado' => '101']);

    $tercero = $orden->procedimientos()->create([
        'examen_id' => $examen->id,
        'fecha' => now(),
        'sede_id' => $this->sede->id,
        'diagnostico_principal' => 'Z017',
        'codigo_finalidad' => '15',
        'codigo_modalidad' => '01',
        'codigo_via_ingreso' => '01',
        'estado' => Estado::TERMINADO->value,
        'empleado_id' => $empleadoDos->id,
    ]);
    Resultado::create(['parametro_id' => $parametro->id, 'procedimiento_id' => $tercero->id, 'resultado' => '102']);

    $reporte = app(ConstruirReporteResultados::class)->paraOrden($orden);

    expect($reporte['firma'])->toBeNull();
    expect($reporte['examenes'])->toHaveCount(3);
    expect($reporte['examenes'][0]['cierra_grupo'])->toBeFalse();
    expect($reporte['examenes'][1]['cierra_grupo'])->toBeTrue();
    expect($reporte['examenes'][2]['cierra_grupo'])->toBeTrue();
    expect($reporte['examenes'][0]['bacteriologo']['firma_src'])->toBeNull();
    expect($reporte['examenes'][1]['bacteriologo']['firma_src'])->toStartWith('data:image/png;base64,');
    expect($reporte['examenes'][2]['bacteriologo']['firma_src'])->toStartWith('data:image/png;base64,');
});

it('calcula el cierre de grupo por orden cuando el reporte mezcla órdenes', function () {
    Storage::fake('local');
    Storage::disk('local')->put('firmas/uno.png', pngTransparente(80, 30));
    Storage::disk('local')->put('firmas/dos.png', pngTransparente(90, 30));

    $empleadoUno = $this->user->empleado;
    $empleadoUno->update(['firma' => 'uno.png']);

    $usuarioDos = User::factory()->create([
        'email' => Str::uuid().'@example.test',
    ]);
    $usuarioDos->assignRole('prestador');
    $empleadoDos = Empleado::factory()->create([
        'user_id' => $usuarioDos->id,
        'empresa_id' => $this->sede->empresa_id,
        'tipo_documento_id' => 1,
        'firma' => 'dos.png',
    ]);

    $examen = Examen::factory()->create();
    $parametro = Parametro::create([
        'nombre' => 'Glucosa',
        'slug' => 'glucosa',
        'tipo_dato' => 'text',
        'unidades' => 'mg/dL',
        'examen_id' => $examen->id,
    ]);
    $paciente = Persona::factory()->create();

    $crearOrden = function (int $numero) use ($paciente): Orden {
        return Orden::create([
            'sede_id' => $this->sede->id,
            'numero' => $numero,
            'paciente_id' => $paciente->id,
            'user_id' => $this->user->id,
            'total' => 0,
        ]);
    };
    $crearProcedimiento = function (Orden $orden, Empleado $empleado, string $resultado) use ($examen, $parametro) {
        $procedimiento = $orden->procedimientos()->create([
            'examen_id' => $examen->id,
            'fecha' => now(),
            'sede_id' => $this->sede->id,
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '15',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
            'estado' => Estado::TERMINADO->value,
            'empleado_id' => $empleado->id,
        ]);
        Resultado::create([
            'parametro_id' => $parametro->id,
            'procedimiento_id' => $procedimiento->id,
            'resultado' => $resultado,
        ]);

        return $procedimiento;
    };

    $ordenA = $crearOrden(872);
    $ordenB = $crearOrden(873);

    // Orden A: X, X, Y. Orden B: X, Y. La lista plana intercala las órdenes.
    $a1 = $crearProcedimiento($ordenA, $empleadoUno, '100');
    $b1 = $crearProcedimiento($ordenB, $empleadoUno, '101');
    $a2 = $crearProcedimiento($ordenA, $empleadoUno, '102');
    $b2 = $crearProcedimiento($ordenB, $empleadoDos, '103');
    $a3 = $crearProcedimiento($ordenA, $empleadoDos, '104');

    $reporte = app(ConstruirReporteResultados::class)
        ->paraProcedimientos(collect([$a1, $b1, $a2, $b2, $a3]));

    $porOrden = collect($reporte['examenes'])->groupBy('orden_numero');

    expect($reporte['firma'])->toBeNull();
    expect($porOrden->get(872)->pluck('cierra_grupo')->all())->toBe([false, true, true]);
    expect($porOrden->get(873)->pluck('cierra_grupo')->all())->toBe([true, true]);
    expect($porOrden->get(872)->pluck('bacteriologo.firma_src')->filter()->count())->toBe(2);
    expect($porOrden->get(873)->pluck('bacteriologo.firma_src')->filter()->count())->toBe(2);
});

it('vuelve a firmar cuando el mismo profesional reaparece', function () {
    Storage::fake('local');
    Storage::disk('local')->put('firmas/uno.png', pngTransparente(80, 30));
    Storage::disk('local')->put('firmas/dos.png', pngTransparente(90, 30));

    $empleadoUno = $this->user->empleado;
    $empleadoUno->update(['firma' => 'uno.png']);

    $usuarioDos = User::factory()->create([
        'email' => Str::uuid().'@example.test',
    ]);
    $usuarioDos->assignRole('prestador');
    $empleadoDos = Empleado::factory()->create([
        'user_id' => $usuarioDos->id,
        'empresa_id' => $this->sede->empresa_id,
        'tipo_documento_id' => 1,
        'firma' => 'dos.png',
    ]);

    $examen = Examen::factory()->create();
    $parametro = Parametro::create([
        'nombre' => 'Glucosa',
        'slug' => 'glucosa',
        'tipo_dato' => 'text',
        'unidades' => 'mg/dL',
        'examen_id' => $examen->id,
    ]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);

    $crearProcedimiento = function (Empleado $empleado, string $resultado) use ($orden, $examen, $parametro) {
        $procedimiento = $orden->procedimientos()->create([
            'examen_id' => $examen->id,
            'fecha' => now(),
            'sede_id' => $this->sede->id,
            'diagnostico_principal' => 'Z017',
            'codigo_finalidad' => '15',
            'codigo_modalidad' => '01',
            'codigo_via_ingreso' => '01',
            'estado' => Estado::TERMINADO->value,
            'empleado_id' => $empleado->id,
        ]);
        Resultado::create([
            'parametro_id' => $parametro->id,
            'procedimiento_id' => $procedimiento->id,
            'resultado' => $resultado,
        ]);

        return $procedimiento;
    };

    // X, Y, X: cada tramo consecutivo cierra con su propia firma.
    $crearProcedimiento($empleadoUno, '100');
    $crearProcedimiento($empleadoDos, '101');
    $crearProcedimiento($empleadoUno, '102');

    $reporte = app(ConstruirReporteResultados::class)->paraOrden($orden);

    expect(collect($reporte['examenes'])->pluck('cierra_grupo')->all())->toBe([true, true, true]);
    expect(collect($reporte['examenes'])->pluck('bacteriologo.firma_src')->filter()->count())->toBe(3);
});

it('genera el reporte sin firma si el archivo no existe', function () {
    Storage::fake('local');
    $empleado = $this->user->empleado;
    $empleado->update(['firma' => 'no-existe.png']);

    $examen = Examen::factory()->create();
    $parametro = Parametro::create([
        'nombre' => 'Glucosa',
        'slug' => 'glucosa',
        'tipo_dato' => 'text',
        'unidades' => 'mg/dL',
        'examen_id' => $examen->id,
    ]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->firstOrFail();
    $procedimiento->update(['empleado_id' => $empleado->id]);
    Resultado::create(['parametro_id' => $parametro->id, 'procedimiento_id' => $procedimiento->id, 'resultado' => '100']);

    $reporte = app(ConstruirReporteResultados::class)->paraOrden($orden);

    expect($reporte['firma']['src'])->toBeNull();
    expect($reporte['firma']['nombre'])->toBe($this->user->name);
});

it('reserva el destino de remisiones al personal y conserva el examen en el ticket', function (string $rol, bool $verDestino) {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());
    $orden->remisiones()->create([
        'cup' => '902299',
        'nombre' => 'Examen remitido en ticket',
        'valor' => 25,
        'destino' => 'Destino exclusivo del personal',
    ]);
    $this->user->syncRoles([$rol]);
    $this->user->givePermissionTo('ver_orden');

    $response = $this->actingAs($this->user)
        ->get(route('ordenes.show', $orden))
        ->assertOk()
        ->assertSee('Examen remitido en ticket')
        ->assertSee('Remisión · CUP 902299');

    if ($verDestino) {
        $response->assertSee('Destino exclusivo del personal');
    } else {
        $response->assertDontSee('Destino exclusivo del personal');
    }
})->with([
    ['prestador', true],
    ['agente', true],
    ['admin', true],
    ['contable', false],
    ['paciente', false],
]);

it('espera a las remisiones y conserva el cierre cuando quedan terminadas', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::TERMINADO->value);
    expect($orden->fresh()->terminada)->not->toBeNull();
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina', 'valor' => 20000, 'destino' => 'Laboratorio externo',
    ]);
    expect($orden->fresh()->terminada)->toBeNull();
    $remision->update(['estado' => Estado::TERMINADO]);
    expect($orden->fresh()->terminada)->not->toBeNull();
    expect(fn () => $remision->update(['estado' => Estado::PROCESO]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($remision->fresh()->estado)->toBe(Estado::TERMINADO);
    expect($orden->fresh()->terminada)->not->toBeNull();
    $remision->delete();
    expect($orden->fresh()->terminada)->not->toBeNull();
});

it('termina una orden de solo remisiones cuando todas terminan, se entregan o se anulan', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());
    $orden->procedimientos->each->delete();
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina', 'valor' => 20000, 'destino' => 'Laboratorio externo',
    ]);
    expect($orden->fresh()->terminada)->toBeNull();
    $remision->update(['estado' => Estado::ANULADO]);
    expect($orden->fresh()->terminada)->not->toBeNull();
    $remision->update(['estado' => Estado::ENTREGADO]);
    expect($orden->fresh()->terminada)->not->toBeNull();
});

it('permite controlar las remisiones desde el detalle y sincroniza el cierre', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::TERMINADO->value);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000, 'destino' => 'Laboratorio externo',
    ]);
    $url = route('ordenes.remisiones.estado', [$orden, $remision]);
    $this->actingAs($admin)->get(route('ordenes.show', $orden))
        ->assertOk()->assertSee($url, false)->assertSee('0 de 1 finalizadas');

    foreach ([Estado::MUESTRA, Estado::PROCESO, Estado::TERMINADO, Estado::ENTREGADO] as $estado) {
        $this->patch($url, ['estado' => $estado->value])->assertRedirect(route('ordenes.show', $orden));
        expect($remision->fresh()->estado)->toBe($estado);
    }
    expect($orden->fresh()->terminada)->not->toBeNull();
    $this->get(route('ordenes.show', $orden))->assertSee('1 de 1 finalizadas');
    $this->patch($url, ['estado' => Estado::PENDIENTE->value])->assertSessionHasErrors('estado');
    expect($orden->fresh()->terminada)->not->toBeNull();
    $this->patch($url, ['estado' => 'inexistente'])->assertSessionHasErrors('estado');
});

it('bloquea retrocesos de remisiones desde el detalle y la edición de la orden', function (Estado $actual, Estado $anterior) {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $examen = Examen::factory()->create(['valor' => 100]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000,
        'destino' => 'Laboratorio externo', 'estado' => $actual,
    ]);
    $terminada = $orden->fresh()->terminada;

    $this->actingAs($admin)->patchJson(route('ordenes.remisiones.estado', [$orden, $remision]), [
        'estado' => $anterior->value,
    ])->assertUnprocessable()->assertJsonValidationErrors('estado');
    $this->putJson(route('ordenes.update', $orden), [
        'numero' => (string) $orden->numero,
        'estado_orden' => $terminada ? 'completada' : 'pendiente',
        'examenes' => [$examen->id => 2],
        'remisiones' => [['id' => $remision->id, 'destino' => 'Otro laboratorio', 'estado' => $anterior->value]],
        'abono' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('estado');

    expect($remision->fresh()->estado)->toBe($actual)
        ->and($remision->fresh()->destino)->toBe('Laboratorio externo')
        ->and($orden->procedimientos()->count())->toBe(1)
        ->and($orden->examenes()->sole()->pivot->cantidad)->toBe(1)
        ->and($orden->fresh()->terminada->equalTo($terminada))->toBeTrue();

    foreach (['ordenes.show', 'ordenes.edit'] as $vista) {
        $respuesta = $this->get(route($vista, $orden))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($respuesta->getContent());
        $xpath = new \DOMXPath($dom);
        $selector = $vista === 'ordenes.show' ? 'estado' : "remisiones[{$remision->id}][estado]";
        expect($xpath->query('//select[@name="'.$selector.'"]/option[@value="'.$anterior->value.'"]')->length)->toBe(0);
    }
})->with([
    [Estado::TERMINADO, Estado::PENDIENTE],
    [Estado::TERMINADO, Estado::MUESTRA],
    [Estado::TERMINADO, Estado::PROCESO],
    [Estado::ENTREGADO, Estado::PENDIENTE],
    [Estado::ENTREGADO, Estado::MUESTRA],
    [Estado::ENTREGADO, Estado::PROCESO],
    [Estado::ENTREGADO, Estado::TERMINADO],
]);

it('permite guardar una remisión finalizada conservando su estado', function (Estado $estado) {
    $examen = Examen::factory()->create(['valor' => 100]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000,
        'destino' => 'Laboratorio externo', 'estado' => $estado,
    ]);

    $this->actingAs($this->user)->put(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 1],
        'remisiones' => [['id' => $remision->id, 'destino' => 'Otro laboratorio']],
        'abono' => 0,
    ])->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();

    expect($remision->fresh()->estado)->toBe($estado)
        ->and($remision->fresh()->destino)->toBe('Otro laboratorio')
        ->and($orden->fresh()->terminada)->not->toBeNull();
})->with([Estado::TERMINADO, Estado::ENTREGADO]);

it('rechaza cambiar una remision de otra orden o sede y exige permiso', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create());
    $otra = crearOrdenParaEdicion($this, Examen::factory()->create());
    $remision = $otra->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina', 'valor' => 20000, 'destino' => 'Laboratorio externo',
    ]);
    $this->actingAs($admin)->patch(route('ordenes.remisiones.estado', [$orden, $remision]), [
        'estado' => Estado::TERMINADO->value,
    ])->assertNotFound();

    $this->actingAs($this->user);
    $otra->update(['sede_id' => Sede::factory()->create()->id]);
    $this->patch(route('ordenes.remisiones.estado', [$otra, $remision]), [
        'estado' => Estado::TERMINADO->value,
    ])->assertForbidden();

    $otra->update(['sede_id' => $this->sede->id]);
    $this->user->syncRoles(['paciente']);
    $this->patch(route('ordenes.remisiones.estado', [$otra, $remision]), [
        'estado' => Estado::TERMINADO->value,
    ])->assertForbidden();
    expect($remision->fresh()->estado)->toBe(Estado::PENDIENTE);
});

it('avanza el procedimiento un estado por clic desde la orden y registra el cambio', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::PENDIENTE->value);
    $procedimiento = $orden->procedimientos()->sole();
    $this->actingAs($admin);

    foreach ([
        [Estado::PENDIENTE, Estado::MUESTRA],
        [Estado::MUESTRA, Estado::PROCESO],
        [Estado::PROCESO, Estado::TERMINADO],
        [Estado::TERMINADO, Estado::ENTREGADO],
    ] as [$actual, $siguiente]) {
        $this->get(route('ordenes.show', $orden))->assertOk()
            ->assertSee('data-avanzar="1"', false)
            ->assertSee('Avanzar a '.$siguiente->nombre())
            ->assertDontSee('Gestionar');
        $this->patch(route('procedimientos.avanzar-estado', $procedimiento), [
            'estado_actual' => $actual->value,
            'estado' => Estado::ANULADO->value, // El destino lo calcula el servidor.
        ])->assertRedirect(route('ordenes.show', $orden));
        expect($procedimiento->fresh()->estado)->toBe($siguiente->value);
        expect($procedimiento->observaciones()->latest('id')->first()->observacion)
            ->toBe('Cambio desde la orden: '.$actual->value.' → '.$siguiente->value.'.');
    }

    expect($orden->fresh()->terminada)->not->toBeNull();
    $this->get(route('ordenes.show', $orden))->assertSee('data-avanzar="0"', false);
});

it('rechaza un clic repetido con un estado anterior sin saltarse etapas', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::PENDIENTE->value);
    $procedimiento = $orden->procedimientos()->sole();
    $url = route('procedimientos.avanzar-estado', $procedimiento);
    $this->actingAs($admin)->patch($url, ['estado_actual' => Estado::PENDIENTE->value])->assertRedirect();
    $this->patchJson($url, ['estado_actual' => Estado::PENDIENTE->value])
        ->assertUnprocessable()->assertJsonValidationErrors('estado_actual');
    expect($procedimiento->fresh()->estado)->toBe(Estado::MUESTRA->value);
    expect($procedimiento->observaciones()->count())->toBe(1);
});

it('no avanza procedimientos entregados ni anulados', function (Estado $estado) {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), $estado->value);
    $procedimiento = $orden->procedimientos()->sole();
    $this->actingAs($admin)->patchJson(route('procedimientos.avanzar-estado', $procedimiento), [
        'estado_actual' => $estado->value,
    ])->assertUnprocessable()->assertJsonValidationErrors('estado_actual');
    expect($procedimiento->fresh()->estado)->toBe($estado->value);
    expect($procedimiento->observaciones()->count())->toBe(0);
})->with([Estado::ENTREGADO, Estado::ANULADO]);

it('conserva el bloqueo RIPS y el acceso al detalle desde el badge', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->sole();
    $procedimiento->forceFill(['rips_procesado_at' => now()])->save();
    $this->actingAs($admin)->get(route('ordenes.show', $orden))->assertOk()
        ->assertSee('data-avanzar="0"', false)
        ->assertSee('data-url="'.route('procedimientos.show', $procedimiento).'"', false)
        ->assertSee('Estado bloqueado por RIPS.');
    $this->patchJson(route('procedimientos.avanzar-estado', $procedimiento), [
        'estado_actual' => Estado::TERMINADO->value,
    ])->assertConflict();
    expect($procedimiento->fresh()->estado)->toBe(Estado::TERMINADO->value);
});

it('exige permiso y sede autorizada para avanzar el procedimiento', function () {
    $orden = crearOrdenParaEdicion($this, Examen::factory()->create(), Estado::PENDIENTE->value);
    $procedimiento = $orden->procedimientos()->sole();
    $url = route('procedimientos.avanzar-estado', $procedimiento);
    $this->user->syncRoles(['agente']);
    $this->actingAs($this->user)->patchJson($url, ['estado_actual' => Estado::PENDIENTE->value])->assertForbidden();

    $this->user->syncRoles(['prestador']);
    $procedimiento->update(['sede_id' => Sede::factory()->create()->id]);
    $this->patchJson($url, ['estado_actual' => Estado::PENDIENTE->value])->assertForbidden();
    expect($procedimiento->fresh()->estado)->toBe(Estado::PENDIENTE->value);
});

it('permite al prestador cambiar el estado de una remisión desde detalle y edición', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000,
        'destino' => 'Laboratorio externo',
    ]);
    $url = route('ordenes.remisiones.estado', [$orden, $remision]);

    $this->actingAs($this->user)->get(route('ordenes.show', $orden))->assertOk()
        ->assertSee('action="'.$url.'"', false);
    $this->get(route('ordenes.edit', $orden))->assertOk()
        ->assertSee('name="remisiones['.$remision->id.'][estado]"', false);

    $this->patch($url, ['estado' => Estado::TERMINADO->value])
        ->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();
    expect($remision->fresh()->estado)->toBe(Estado::TERMINADO);

    $this->put(route('ordenes.update', $orden), [
        'examenes' => [$examen->id => 1],
        'remisiones' => [[
            'id' => $remision->id,
            'destino' => $remision->destino,
            'estado' => Estado::ENTREGADO->value,
        ]],
        'abono' => 0,
    ])->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();

    expect($remision->fresh()->estado)->toBe(Estado::ENTREGADO);
});

it('reserva los cambios de estado desde la orden a usuarios que no son prestadores', function (array $roles) {
    $this->user->syncRoles($roles);
    $this->user->givePermissionTo('gestionar_procedimiento');
    $examen = Examen::factory()->create(['valor' => 100]);
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $procedimiento = $orden->procedimientos()->sole();
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000,
        'destino' => 'Laboratorio externo',
    ]);

    $this->actingAs($this->user)->get(route('ordenes.show', $orden))->assertOk()
        ->assertSee($examen->nombre)
        ->assertSee($remision->nombre)
        ->assertDontSee('action="'.route('procedimientos.avanzar-estado', $procedimiento).'"', false)
        ->assertDontSee('action="'.route('ordenes.remisiones.estado', [$orden, $remision]).'"', false)
        ->assertDontSee('El estado se guarda al cambiarlo.');
    $this->get(route('ordenes.edit', $orden))->assertOk()
        ->assertDontSee('name="estado_orden"', false)
        ->assertDontSee('name="remisiones['.$remision->id.'][estado]"', false);

    $this->patchJson(route('procedimientos.avanzar-estado', $procedimiento), [
        'estado_actual' => Estado::TERMINADO->value,
    ])->assertForbidden();
    $this->patchJson(route('ordenes.remisiones.estado', [$orden, $remision]), [
        'estado' => Estado::TERMINADO->value,
    ])->assertForbidden();

    $datos = [
        'examenes' => [$examen->id => 1],
        'remisiones' => [['id' => $remision->id, 'destino' => 'Otro laboratorio']],
        'abono' => 0,
    ];
    $alterados = $datos;
    $alterados['remisiones'][0]['estado'] = Estado::TERMINADO->value;
    $this->putJson(route('ordenes.update', $orden), $alterados)
        ->assertUnprocessable()->assertJsonValidationErrors('remisiones.0.estado');
    $this->putJson(route('ordenes.update', $orden), $datos + ['estado_orden' => 'completada'])
        ->assertUnprocessable()->assertJsonValidationErrors('estado_orden');

    expect($procedimiento->fresh()->estado)->toBe(Estado::TERMINADO->value)
        ->and($procedimiento->observaciones()->count())->toBe(0)
        ->and($remision->fresh()->estado)->toBe(Estado::PENDIENTE)
        ->and($remision->fresh()->destino)->toBe('Laboratorio externo')
        ->and($orden->fresh()->terminada)->toBeNull();

    $this->put(route('ordenes.update', $orden), $datos)
        ->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();
    expect($remision->fresh()->estado)->toBe(Estado::PENDIENTE)
        ->and($remision->fresh()->destino)->toBe('Otro laboratorio')
        ->and($orden->fresh()->terminada)->toBeNull();
})->with([
    'agente' => [['agente']],
]);

it('permite al administrador cambiar el estado de una remisión desde la edición', function () {
    $examen = Examen::factory()->create();
    $orden = crearOrdenParaEdicion($this, $examen, Estado::TERMINADO->value);
    $remision = $orden->remisiones()->create([
        'cup' => '903895', 'nombre' => 'Creatinina remitida', 'valor' => 20000,
        'destino' => 'Laboratorio externo',
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('ordenes.edit', $orden))->assertOk()
        ->assertSee('name="estado_orden"', false)
        ->assertSee('name="remisiones['.$remision->id.'][estado]"', false);
    $this->put(route('ordenes.update', $orden), [
        'numero' => (string) $orden->numero,
        'estado_orden' => 'completada',
        'examenes' => [$examen->id => 1],
        'remisiones' => [['id' => $remision->id, 'destino' => $remision->destino, 'estado' => Estado::TERMINADO->value]],
        'abono' => 0,
    ])->assertRedirect(route('ordenes.show', $orden))->assertSessionHasNoErrors();

    expect($remision->fresh()->estado)->toBe(Estado::TERMINADO)
        ->and($orden->fresh()->terminada)->not->toBeNull();
});
