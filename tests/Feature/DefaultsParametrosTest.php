<?php

use App\Estado;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Resultado;
use App\Models\Sede;
use App\Models\User;
use App\Services\ActualizarDefaultsParametros;
use Database\Seeders\PaisSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class, TestDataSeeder::class]);
    $this->sedeDefaults = Sede::factory()->create();
    $this->examenDefaults = Examen::factory()->create();
    $this->ordenDefaults = Orden::create([
        'sede_id' => $this->sedeDefaults->id,
        'paciente_id' => Persona::factory()->create()->id,
        'user_id' => User::factory()->create()->id,
        'numero' => 'MODA-1', 'total' => 0,
    ]);
    $this->parametroDefaults = Parametro::create([
        'examen_id' => $this->examenDefaults->id,
        'nombre' => 'Resultado sintético', 'slug' => 'sintetico',
        'tipo_dato' => 'text', 'default' => 'Anterior',
    ]);
});

function agregarCasosDefault($test, array $valores, Estado $estado = Estado::TERMINADO, ?Parametro $parametro = null): void
{
    $parametro ??= $test->parametroDefaults;
    foreach ($valores as $valor) {
        $procedimiento = $test->ordenDefaults->procedimientos()->create([
            'examen_id' => $parametro->examen_id,
            'sede_id' => $test->sedeDefaults->id,
            'fecha' => now(), 'estado' => $estado->value,
            'diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15',
            'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01',
        ]);
        Resultado::create([
            'procedimiento_id' => $procedimiento->id,
            'parametro_id' => $parametro->id, 'resultado' => $valor,
        ]);
    }
}

it('cambia el default únicamente cuando la moda supera estrictamente el 80 por ciento', function (int $frecuencia, int $total, bool $cambia) {
    agregarCasosDefault($this, [...array_fill(0, $frecuencia, 'Negativo'), ...array_fill(0, $total - $frecuencia, 'Positivo')]);
    $resumen = app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe($cambia ? 'Negativo' : 'Anterior')
        ->and($resumen['actualizados'])->toBe($cambia ? 1 : 0);
})->with([
    [0, 0, false], [4, 5, false], [7, 10, false], [5, 10, false],
    [9, 10, true], [81, 100, true], [1, 1, true],
]);

it('omite blancos y cuenta cero como un resultado válido', function () {
    $this->parametroDefaults->update(['tipo_dato' => 'number']);
    agregarCasosDefault($this, ['0', ' 0 ', '0', '0', '0', '0', '0', '0', '0', '1', null, '', '   ', "\t\n\r"]);
    app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe('0');
});

it('usa resultados terminados y entregados y excluye anulados, pendientes y eliminados', function () {
    agregarCasosDefault($this, array_fill(0, 5, 'Negativo'));
    agregarCasosDefault($this, ['Negativo', 'Negativo', 'Negativo', 'Negativo', 'Positivo'], Estado::ENTREGADO);
    foreach ([Estado::PENDIENTE, Estado::MUESTRA, Estado::PROCESO, Estado::ANULADO] as $estado) {
        agregarCasosDefault($this, array_fill(0, 10, 'Positivo'), $estado);
    }
    agregarCasosDefault($this, array_fill(0, 10, 'Positivo'));
    $this->ordenDefaults->procedimientos()->latest('id')->take(10)->get()->each->delete();
    app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe('Negativo');
});

it('calcula cada parámetro por separado y no combina mayúsculas con minúsculas', function () {
    agregarCasosDefault($this, ['Negativo', 'Negativo', 'Negativo', 'Negativo', 'NEGATIVO']);
    $otro = Parametro::create([
        'examen_id' => $this->examenDefaults->id, 'nombre' => 'Otro', 'slug' => 'otro',
        'tipo_dato' => 'text', 'default' => null,
    ]);
    agregarCasosDefault($this, array_fill(0, 10, 'Positivo'), parametro: $otro);
    app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe('Anterior')
        ->and($otro->fresh()->default)->toBe('Positivo');
});

it('valida la moda según el tipo y las opciones actuales del parámetro', function (string $tipo, string $valor, ?string $opcion, bool $valido) {
    $this->parametroDefaults->update(['tipo_dato' => $tipo]);
    if ($opcion !== null) {
        $this->parametroDefaults->opciones()->create(['valor' => $opcion]);
    }
    agregarCasosDefault($this, array_fill(0, 10, $valor));
    app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe($valido ? $valor : 'Anterior');
})->with([
    ['number', '12.5', null, true],
    ['number', 'No numérico', null, false],
    ['number', '1e999', null, false],
    ['date', '2026-11-30', null, true],
    ['date', '2026-02-30', null, false],
    ['select', 'Negativo', 'Negativo', true],
    ['select', 'Opción retirada', 'Negativo', false],
    ['textarea', 'Texto sintético', null, true],
]);

it('no modifica resultados ni procedimientos y repetir el cálculo no escribe de nuevo', function () {
    agregarCasosDefault($this, array_fill(0, 10, 'Negativo'));
    $resultados = DB::table('resultados')->orderBy('id')->get()->toJson();
    $procedimientos = DB::table('procedimientos')->orderBy('id')->get()->toJson();
    // Guardar resultados no actualiza defaults; la operación es independiente.
    expect($this->parametroDefaults->fresh()->default)->toBe('Anterior');
    app(ActualizarDefaultsParametros::class)->actualizar();
    $fecha = $this->parametroDefaults->fresh()->updated_at;
    $this->travel(1)->days();
    $resumen = app(ActualizarDefaultsParametros::class)->actualizar();
    expect($resumen['actualizados'])->toBe(0)
        ->and($this->parametroDefaults->fresh()->updated_at->equalTo($fecha))->toBeTrue()
        ->and(DB::table('resultados')->orderBy('id')->get()->toJson())->toBe($resultados)
        ->and(DB::table('procedimientos')->orderBy('id')->get()->toJson())->toBe($procedimientos);
});

it('no sobrescribe un default modificado mientras se calculaba la moda', function () {
    agregarCasosDefault($this, array_fill(0, 10, 'Negativo'));
    $cambiado = false;
    DB::listen(function ($consulta) use (&$cambiado) {
        if (! $cambiado && str_contains($consulta->sql, 'SUM(COUNT(*)) OVER')) {
            $cambiado = true;
            $this->parametroDefaults->update(['default' => 'Cambio manual']);
        }
    });
    $resumen = app(ActualizarDefaultsParametros::class)->actualizar();
    expect($this->parametroDefaults->fresh()->default)->toBe('Cambio manual')
        ->and($resumen['actualizados'])->toBe(0);
});

it('permite revisar candidatos sin efectuar cambios', function () {
    agregarCasosDefault($this, array_fill(0, 10, 'Negativo'));
    $this->artisan('parametros:actualizar-defaults --dry-run')->assertSuccessful()
        ->expectsOutput('Parámetros revisados: 1. Candidatos: 1. Actualizados: 0.');
    expect($this->parametroDefaults->fresh()->default)->toBe('Anterior');
    $this->artisan('parametros:actualizar-defaults')->assertSuccessful();
    expect($this->parametroDefaults->fresh()->default)->toBe('Negativo');
});

it('evita ejecuciones simultáneas y libera el bloqueo si hay una falla', function () {
    $bloqueo = Cache::lock('parametros:actualizar-defaults', 7200);
    expect($bloqueo->get())->toBeTrue();
    $this->artisan('parametros:actualizar-defaults')->assertSuccessful()
        ->expectsOutput('Ya hay una actualización de defaults en ejecución.');
    $bloqueo->release();
    $servicio = Mockery::mock(ActualizarDefaultsParametros::class);
    $servicio->shouldReceive('actualizar')->once()->andThrow(new RuntimeException('Falla sintética'));
    $this->app->instance(ActualizarDefaultsParametros::class, $servicio);
    $this->artisan('parametros:actualizar-defaults')->assertFailed();
    $nuevoBloqueo = Cache::lock('parametros:actualizar-defaults', 7200);
    expect($nuevoBloqueo->get())->toBeTrue();
    $nuevoBloqueo->release();
});

it('se programa el día 14 a las 03:00 de Bogotá en segundo plano y sin solaparse', function () {
    $eventos = collect(app(Schedule::class)->events())
        ->filter(fn ($evento) => str_contains($evento->command ?? '', 'parametros:actualizar-defaults'));
    expect($eventos)->toHaveCount(1);
    $evento = $eventos->sole();
    expect($evento->expression)->toBe('0 3 14 * *')
        ->and($evento->timezone)->toBe('America/Bogota')
        ->and($evento->runInBackground)->toBeTrue()
        ->and($evento->withoutOverlapping)->toBeTrue()
        ->and($evento->onOneServer)->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-14 03:00:00', 'America/Bogota'));
    expect($evento->isDue($this->app))->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-13 03:00:00', 'America/Bogota'));
    expect($evento->isDue($this->app))->toBeFalse();
});
