<?php

use App\Models\Examen;
use App\Models\Parametro;
use App\Models\Persona;
use App\Models\Sede;
use App\Models\User;
use App\Services\Legacy\EstadoDestino;
use App\Services\Legacy\LeerVolcadoSql;
use App\Services\Legacy\NormalizarOperaciones;
use App\Services\Legacy\ReemplazarOperaciones;
use Database\Seeders\PaisSeeder;
use Database\Seeders\TestDataSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([PaisSeeder::class, TipoDocumentoSeeder::class]);
    $this->sedeLegacy = Sede::factory()->create();
    $this->usuarioLegacy = User::factory()->create();
    $this->examenLegacy = Examen::factory()->create(['nombre' => 'Examen sintético']);
    $this->parametroLegacy = Parametro::create(['examen_id' => $this->examenLegacy->id, 'nombre' => 'Resultado', 'slug' => 'resultado', 'tipo_dato' => 'text', 'posicion' => 1]);
    $this->municipioLegacy = DB::table('municipios')->insertGetId([
        'departamento' => 'Prueba', 'codigo_departamento' => '01', 'municipio' => 'Municipio de prueba', 'codigo_municipio' => '001',
    ]);
    $this->origenLegacy = array_fill_keys(LeerVolcadoSql::TABLAS, []);
    $this->origenLegacy['personas'][100] = [
        'id' => '100', 'tID' => 'CC', 'numero_doc' => 'PRUEBA-100', 'extranjero' => '0',
        'primer_nombre' => 'Paciente sintético', 'segundo_nombre' => null, 'primer_apellido' => 'Prueba', 'segundo_apellido' => null,
        'sexo' => 'M', 'fecha_nacimiento' => '1990-01-01', 'created_at' => '2020-01-01 00:00:00', 'updated_at' => null,
    ];
    $this->origenLegacy['contactos'][200] = [
        'id' => '200', 'persona_id' => '100', 'telefono' => '3000000000', 'email' => 'sintetico@example.test',
        'municipio_id' => '900', 'direccion' => 'Dirección de prueba', 'rural' => '1', 'whatsapp' => '1',
        'created_at' => '2020-01-01 00:00:00', 'updated_at' => null,
    ];
    $this->origenLegacy['municipios'][900] = ['id' => '900', 'cod_dep' => '1', 'cod_mun' => '1'];
    $this->origenLegacy['examens'][50] = ['id' => '50', 'nombre_examen' => 'Examen sintético', 'CUP' => $this->examenLegacy->cup];
    $this->origenLegacy['procedimientos'][300] = [
        'id' => '300', 'factura' => '80', 'examen_id' => '50', 'persona_id' => '100', 'prestador_id' => '1',
        'fecha_procedimiento' => '2020-01-01', 'resultado' => json_encode(['data' => [['resultado' => '0']], 'links' => ['persona_id' => '100']]),
        'created_at' => '2020-01-01 00:00:00', 'updated_at' => null,
    ];
    $this->mapaLegacy = ['sede_id' => $this->sedeLegacy->id, 'usuario_id' => $this->usuarioLegacy->id];
    $this->legacyTemp = sys_get_temp_dir().'/legacy-'.Str::uuid();
    File::makeDirectory($this->legacyTemp, 0700, true);
});

afterEach(function () {
    File::deleteDirectory($this->legacyTemp);
});

test('normaliza vínculos contactos y resultados sin escribir ninguna tabla', function () {
    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect($writes)->toBe([]);
    expect($plan['tablas'])->toHaveKeys(NormalizarOperaciones::DESTINOS);
    expect($plan['tablas'])->not->toHaveKeys(['examenes', 'parametros', 'sedes', 'users', 'municipios']);
    expect($plan['tablas']['personas'][0]['sexo'])->toBe('M');
    expect($plan['tablas']['personas'][0]['pais_origen'])->toBe('170');
    expect($plan['tablas']['direcciones'][0]['municipio_id'])->toBe($this->municipioLegacy);
    expect($plan['tablas']['direcciones'][0]['zona'])->toBe('01');
    expect($plan['tablas']['telefonos'][0]['numero'])->toBe('3000000000');
    expect($plan['tablas']['correos_electronicos'][0]['email'])->toBe('sintetico@example.test');
    expect($plan['tablas']['procedimientos'][0]['examen_id'])->toBe($this->examenLegacy->id);
    expect($plan['tablas']['procedimientos'][0]['empleado_id'])->toBeNull();
    expect($plan['tablas']['resultados'][0]['parametro_id'])->toBe($this->parametroLegacy->id);
    expect($plan['tablas']['resultados'][0]['resultado'])->toBe('0');
    expect($plan['tablas']['ordenes_medicas'][0]['total'])->toBeNull();
    expect($plan['apto_para_importar'])->toBeFalse();
    expect($plan['legado']['contactos'][200]['whatsapp'])->toBe('1');
});

test('detecta documentos duplicados sin fusionar personas automáticamente', function () {
    $this->origenLegacy['personas'][101] = [...$this->origenLegacy['personas'][100], 'id' => '101', 'primer_nombre' => 'Otra identidad'];
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect($plan['tablas']['personas'])->toHaveCount(2);
    expect(array_column($plan['incidencias'], 'codigo'))->toContain('documento_duplicado');
    $this->mapaLegacy['fusionar_personas'] = [101 => 100];
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect($plan['tablas']['personas'])->toHaveCount(1);
    expect($plan['equivalencias']['personas'][100])->toBe($plan['equivalencias']['personas'][101]);
});

test('no adivina país tipo de documento ni fechas anómalas', function () {
    $this->origenLegacy['personas'][100]['extranjero'] = '1';
    $this->origenLegacy['personas'][100]['tID'] = 'PS';
    $this->origenLegacy['procedimientos'][300]['fecha_procedimiento'] = '0006-09-20';
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect(array_column($plan['incidencias'], 'codigo'))->toContain('pais_origen_desconocido', 'tipo_documento_sin_equivalencia', 'fecha_procedimiento_no_valida');
    expect($plan['tablas']['personas'][0]['pais_origen'])->toBeNull();
});

test('detecta un CUPS discrepante aunque coincida el nombre sin cambiar el catálogo', function () {
    $this->origenLegacy['examens'][50]['CUP'] = '999999';
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect(array_column($plan['incidencias'], 'codigo'))->toContain('cup_discrepante');
    expect($this->examenLegacy->fresh()->cup)->not->toBe('999999');
});

test('admite el JSON directo y denuncia claves sin parámetro sin perder su original', function () {
    $this->origenLegacy['procedimientos'][300]['resultado'] = json_encode(['data' => ['resultado' => 'Valor sintético', 'otro' => 'Sin correspondencia']]);
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect($plan['tablas']['resultados'])->toHaveCount(1);
    expect(array_column($plan['incidencias'], 'codigo'))->toContain('parametro_sin_equivalencia');
    expect(json_decode($plan['legado']['procedimientos'][300]['resultado'], true)['data']['otro'])->toBe('Sin correspondencia');
});

test('el lector conserva escapes comas punto y coma y NULL sin ejecutar el SQL', function () {
    $archivo = $this->legacyTemp.'/fuente.sql';
    file_put_contents($archivo, <<<'SQL'
-- Un comentario y DDL que nunca deben ejecutarse
DROP TABLE personas;
INSERT INTO `personas` (`id`, `nombre`, `extra`) VALUES
(1, 'O\'Brien; coma, barra \\ y salto\n', NULL), (2, 'comilla ''doble''', '0');
INSERT INTO `examens` (`id`) VALUES (1);
INSERT INTO `procedimientos` (`id`) VALUES (1);
INSERT INTO `users` (`id`, `password`) VALUES (1, 'NO IMPORTAR');
SQL);
    $tablas = app(LeerVolcadoSql::class)->leer($archivo);
    expect($tablas['personas'][1]['nombre'])->toBe("O'Brien; coma, barra \\ y salto\n");
    expect($tablas['personas'][1]['extra'])->toBeNull();
    expect($tablas['personas'][2]['nombre'])->toBe("comilla 'doble'");
    expect($tablas)->not->toHaveKey('users');
    expect(DB::table('personas')->count())->toBe(0);
});

test('rechaza expresiones y volcados incompletos', function (string $sql) {
    $archivo = $this->legacyTemp.'/invalido.sql';
    file_put_contents($archivo, $sql);
    expect(fn () => app(LeerVolcadoSql::class)->leer($archivo))->toThrow(RuntimeException::class);
})->with([
    'INSERT INTO `personas` (`id`) VALUES (SLEEP(10));',
    "INSERT INTO `personas` (`id`) VALUES ('sin cierre);",
    'INSERT INTO `personas` (`id`) VALUES (1)',
]);

test('separa dependencias dudosas y calcula totales con precios actuales autorizados', function () {
    $this->seed(TestDataSeeder::class);
    $this->origenLegacy['personas'][101] = [...$this->origenLegacy['personas'][100], 'id' => '101', 'numero_doc' => 'PRUEBA-101'];
    $this->origenLegacy['procedimientos'][301] = [...$this->origenLegacy['procedimientos'][300], 'id' => '301', 'persona_id' => '101', 'fecha_procedimiento' => '0006-09-20'];
    $this->mapaLegacy += [
        'separar_pendientes' => true, 'valoracion' => 'precios_actuales',
        'campos_operativos' => ['diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15', 'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01', 'codigo_servicio' => 706],
    ];
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    expect($plan['apto_para_importar'])->toBeTrue();
    expect($plan['tablas']['procedimientos'])->toHaveCount(1);
    expect($plan['tablas']['ordenes_medicas'])->toHaveCount(1);
    expect($plan['tablas']['ordenes_medicas'][0]['total'])->toBe(number_format((float) $this->examenLegacy->valor, 2, '.', ''));
    expect($plan['pendientes']['procedimientos'])->toHaveKey(301);
    expect($plan['tablas']['resultados'])->toHaveCount(1);
});

test('reemplaza operaciones preserva catálogos y contactos de sede y rechaza planes obsoletos', function () {
    $this->seed(TestDataSeeder::class);
    $personaAnterior = Persona::create(['primer_nombre' => 'Anterior', 'primer_apellido' => 'Prueba',
        'numero_documento' => 'ANTERIOR', 'tipo_documento_id' => DB::table('tipo_documentos')->where('cod_rips', 'CC')->value('id')]);
    $telefonoAnterior = $personaAnterior->telefonos()->create(['numero' => '1111111111']);
    $telefonoSede = $this->sedeLegacy->telefonos()->create(['numero' => '9999999999']);
    $this->mapaLegacy += ['separar_pendientes' => true, 'valoracion' => 'precios_actuales',
        'campos_operativos' => ['diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15', 'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01', 'codigo_servicio' => 706]];
    $estado = new EstadoDestino;
    $antes = $estado->capturar();
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    $plan['destino_antes'] = $antes;
    $resumen = app(ReemplazarOperaciones::class)->aplicar($plan);
    expect($resumen['catalogos_sin_cambios'])->toBeTrue();
    expect($estado->capturar()['protegidas'])->toBe($antes['protegidas']);
    expect(DB::table('personas')->count())->toBe(1);
    expect(DB::table('resultados')->count())->toBe(1);
    expect($telefonoSede->fresh()->numero)->toBe('9999999999');
    expect($telefonoAnterior->fresh())->toBeNull();
    expect($personaAnterior->fresh())->toBeNull();
    expect(fn () => app(ReemplazarOperaciones::class)->aplicar($plan))->toThrow(RuntimeException::class);
});

test('revierte los borrados y las inserciones si falla una restricción', function () {
    $this->seed(TestDataSeeder::class);
    Persona::create(['primer_nombre' => 'Anterior', 'primer_apellido' => 'Prueba',
        'numero_documento' => 'ANTERIOR', 'tipo_documento_id' => DB::table('tipo_documentos')->where('cod_rips', 'CC')->value('id')]);
    $this->mapaLegacy += ['separar_pendientes' => true, 'valoracion' => 'precios_actuales',
        'campos_operativos' => ['diagnostico_principal' => 'Z017', 'codigo_finalidad' => '15', 'codigo_modalidad' => '01', 'codigo_via_ingreso' => '01', 'codigo_servicio' => 706]];
    $estado = new EstadoDestino;
    $antes = $estado->capturar();
    $plan = app(NormalizarOperaciones::class)->preparar($this->origenLegacy, $this->mapaLegacy);
    $plan['destino_antes'] = $antes;
    $plan['tablas']['resultados'][0]['parametro_id'] = 999999;
    expect(fn () => app(ReemplazarOperaciones::class)->aplicar($plan))->toThrow(QueryException::class);
    expect($estado->capturar())->toBe($antes);
});
