<?php

namespace Tests\Feature\Instancias;

use App\Models\User;
use Database\Seeders\RolesYPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActualizacionWebTest extends TestCase
{
    use RefreshDatabase;

    private string $directorio;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesYPermisosSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->directorio = sys_get_temp_dir().'/dinamylab-actualizacion-'.Str::uuid();
        mkdir($this->directorio.'/migraciones', 0700, true);
        config(['instancias.actual' => null, 'instancias.hosts' => [],
            'actualizaciones.directorio' => $this->directorio.'/privado',
            'actualizaciones.migraciones' => $this->directorio.'/migraciones']);
        $this->migration('2026_12_05_900001_crear_prueba', <<<'PHP'
return new class extends \Illuminate\Database\Migrations\Migration {
    public function up(): void {
        \Illuminate\Support\Facades\Schema::create('actualizacion_web_prueba', function ($tabla) {
            $tabla->id(); $tabla->string('nombre');
        });
        \Illuminate\Support\Facades\DB::table('actualizacion_web_prueba')->insert(['nombre' => 'Dato conservado']);
    }
};
PHP);
        $this->migration('2026_12_05_900002_ampliar_prueba', <<<'PHP'
return new class extends \Illuminate\Database\Migrations\Migration {
    public function up(): void {
        \Illuminate\Support\Facades\Schema::table('actualizacion_web_prueba', function ($tabla) {
            $tabla->boolean('nuevo')->default(false);
        });
    }
};
PHP);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directorio);
        parent::tearDown();
    }

    private function migration(string $nombre, string $contenido): void
    {
        file_put_contents($this->directorio.'/migraciones/'.$nombre.'.php', "<?php\n".$contenido);
    }

    private function iniciar(): array
    {
        return $this->postJson(route('actualizaciones.iniciar'))->assertOk()->json();
    }

    private function avanzar(array $estado): array
    {
        return $this->postJson(route('actualizaciones.avanzar'), [
            'ejecucion' => $estado['ejecucion'], 'paso' => $estado['siguiente'],
        ])->assertOk()->json();
    }

    public function test_solo_administracion_puede_consultar_o_aplicar_actualizaciones(): void
    {
        $prestador = User::factory()->create();
        $prestador->assignRole('prestador');
        $this->actingAs($prestador)->get(route('actualizaciones.index'))->assertForbidden();
        $this->getJson(route('actualizaciones.estado'))->assertForbidden();
        $this->postJson(route('actualizaciones.iniciar'))->assertForbidden();
        $this->postJson(route('actualizaciones.avanzar'), [])->assertForbidden();
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
    }

    public function test_el_menu_no_bloquea_la_aplicacion_si_una_cache_antigua_no_contiene_las_rutas_nuevas(): void
    {
        $rutas = new RouteCollection;
        foreach ($this->app['router']->getRoutes() as $ruta) {
            if (! str_starts_with($ruta->getName() ?? '', 'actualizaciones.')) {
                $rutas->add($ruta);
            }
        }
        $this->app['router']->setRoutes($rutas);
        $this->app['url']->setRoutes($rutas);
        $this->assertFalse(Route::has('actualizaciones.index'));
        Artisan::shouldReceive('call')->never();
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('Actualizaciones');
    }

    public function test_el_navegador_accede_desde_peploy_test_y_los_get_no_aplican_migraciones(): void
    {
        Artisan::shouldReceive('call')->never();
        $this->get('/peploy-test')->assertRedirect(route('actualizaciones.index'));
        $this->get(route('actualizaciones.index'))->assertOk()->assertSee('Aplicar actualizaciones');
        $this->getJson(route('actualizaciones.estado'))->assertOk()->assertJsonPath('ejecucion', null);
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
    }

    public function test_el_estado_inicial_y_los_formularios_funcionan_sin_cargar_el_paquete_javascript(): void
    {
        Artisan::shouldReceive('call')->never();
        $respuesta = $this->get(route('actualizaciones.index'))->assertOk()
            ->assertSee('Listo para comprobar y aplicar las actualizaciones pendientes.')
            ->assertDontSee('Consultando el estado')
            ->assertSee(asset('js/actualizaciones.js').'?v=', false)
            ->assertSee('data-actualizador-web', false);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
        $xpath = new \DOMXPath($dom);
        $boton = $xpath->query('//*[@data-aplicar]')->item(0);
        $this->assertFalse($boton->hasAttribute('disabled'));
        $this->assertSame('POST', $xpath->query('//form[@data-aplicar-form]')->item(0)->getAttribute('method'));
        $this->assertSame('GET', $xpath->query('//form[@data-consultar-form]')->item(0)->getAttribute('method'));
        $this->getJson(route('actualizaciones.index'))->assertOk()->assertJsonPath('ejecucion', null)->assertJsonCount(0, 'pasos');
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
    }

    public function test_se_puede_preparar_y_aplicar_un_paso_con_formularios_html(): void
    {
        Artisan::shouldReceive('call')->never();
        $this->post(route('actualizaciones.iniciar'))->assertRedirect(route('actualizaciones.index'));
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
        $estado = $this->getJson(route('actualizaciones.estado'))->assertOk()->json();
        $this->get(route('actualizaciones.index'))->assertOk()->assertSee('Aplicar siguiente paso')
            ->assertSee('2026_12_05_900001_crear_prueba');
        $this->post(route('actualizaciones.avanzar'), ['ejecucion' => $estado['ejecucion'], 'paso' => $estado['siguiente']])
            ->assertRedirect(route('actualizaciones.index'));
        $this->assertTrue(Schema::hasTable('actualizacion_web_prueba'));
        $this->assertFalse(Schema::hasColumn('actualizacion_web_prueba', 'nuevo'));
        $this->get(route('actualizaciones.index'))->assertOk()->assertSee('1 de 5 pasos completados.');
        $this->post(route('actualizaciones.avanzar'), ['ejecucion' => $estado['ejecucion'], 'paso' => $estado['siguiente']])
            ->assertRedirect(route('actualizaciones.index'))->assertSessionHas('error');
        $this->assertFalse(Schema::hasColumn('actualizacion_web_prueba', 'nuevo'));
    }

    public function test_un_error_de_almacenamiento_se_muestra_en_el_html_sin_esperar_javascript(): void
    {
        $archivo = $this->directorio.'/no-es-directorio';
        file_put_contents($archivo, 'Prueba');
        config(['actualizaciones.directorio' => $archivo]);
        $this->get(route('actualizaciones.index'))->assertOk()->assertSee('No se pudo consultar el estado')
            ->assertSee('permisos de storage')->assertDontSee('Consultando el estado');
    }

    public function test_las_mutaciones_requieren_csrf(): void
    {
        $this->app['env'] = 'local';
        $this->postJson(route('actualizaciones.iniciar'))->assertStatus(419);
    }

    public function test_preparar_y_reanudar_no_ejecuta_migraciones(): void
    {
        Artisan::shouldReceive('call')->never();
        $inicio = $this->iniciar();
        $this->assertCount(5, $inicio['pasos']);
        $this->assertSame('migracion:2026_12_05_900001_crear_prueba', $inicio['siguiente']);
        $this->assertSame($inicio['ejecucion'], $this->iniciar()['ejecucion']);
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
        $this->assertStringNotContainsString('huella', json_encode($inicio));
        $this->assertSame(0600, fileperms($this->directorio.'/privado/estado.json') & 0777);
    }

    public function test_funciona_aunque_la_cache_de_configuracion_aun_no_incluya_el_archivo_nuevo(): void
    {
        $this->app->useStoragePath($this->directorio.'/storage');
        config(['actualizaciones' => null]);
        Artisan::shouldReceive('call')->never();
        $inicio = $this->iniciar();
        $this->assertCount(3, $inicio['pasos']);
        $this->assertFileExists($this->directorio.'/storage/app/private/actualizaciones/estado.json');
    }

    public function test_aplica_una_migracion_por_peticion_y_conserva_los_registros(): void
    {
        Artisan::shouldReceive('call')->never();
        $inicio = $this->iniciar();
        $estado = $this->avanzar($inicio);
        $this->assertTrue(Schema::hasTable('actualizacion_web_prueba'));
        $this->assertFalse(Schema::hasColumn('actualizacion_web_prueba', 'nuevo'));
        $this->assertSame('completado', $estado['pasos'][0]['estado']);
        $this->postJson(route('actualizaciones.avanzar'), [
            'ejecucion' => $inicio['ejecucion'], 'paso' => $inicio['siguiente'],
        ])->assertConflict();
        $this->assertFalse(Schema::hasColumn('actualizacion_web_prueba', 'nuevo'));
        $estado = $this->avanzar($estado);
        $this->assertTrue(Schema::hasColumn('actualizacion_web_prueba', 'nuevo'));
        $this->assertDatabaseHas('actualizacion_web_prueba', ['nombre' => 'Dato conservado', 'nuevo' => false]);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'email' => $this->admin->email]);
        $this->assertSame('config:cache', $estado['siguiente']);
    }

    public function test_finaliza_las_caches_y_no_repite_migraciones_al_reiniciar(): void
    {
        foreach (['config:cache', 'route:cache', 'view:cache'] as $comando) {
            Artisan::shouldReceive('call')->with($comando)->once()->andReturn(0);
        }
        $estado = $this->iniciar();
        while ($estado['siguiente']) {
            $estado = $this->avanzar($estado);
        }
        $this->assertTrue($estado['completado']);
        $nuevo = $this->iniciar();
        $this->assertNotSame($estado['ejecucion'], $nuevo['ejecucion']);
        $this->assertCount(3, $nuevo['pasos']);
        $this->assertSame(1, DB::table('actualizacion_web_prueba')->count());
    }

    public function test_el_bloqueo_impide_actualizaciones_simultaneas(): void
    {
        $this->iniciar();
        $bloqueo = fopen($this->directorio.'/privado/ejecucion.lock', 'c');
        flock($bloqueo, LOCK_EX | LOCK_NB);
        try {
            $this->postJson(route('actualizaciones.iniciar'))->assertConflict();
            $this->getJson(route('actualizaciones.estado'))->assertOk()->assertJsonPath('en_ejecucion', true);
            $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
        } finally {
            fclose($bloqueo);
        }
    }

    public function test_no_admite_comandos_o_archivos_enviados_por_el_cliente(): void
    {
        $inicio = $this->iniciar();
        foreach (['migrate:fresh', '../../archivo.php', 'migrate --force'] as $paso) {
            $this->postJson(route('actualizaciones.avanzar'), [
                'ejecucion' => $inicio['ejecucion'], 'paso' => $paso,
            ])->assertConflict();
        }
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
    }

    public function test_una_interrupcion_sin_registro_de_migracion_bloquea_la_repeticion(): void
    {
        $this->iniciar();
        $ruta = $this->directorio.'/privado/estado.json';
        $estado = json_decode(file_get_contents($ruta), true);
        $estado['pasos'][0]['estado'] = 'ejecutando';
        file_put_contents($ruta, json_encode($estado));
        $this->getJson(route('actualizaciones.estado'))->assertOk()
            ->assertJsonPath('bloqueado', true)->assertJsonPath('pasos.0.estado', 'interrumpido');
        $this->postJson(route('actualizaciones.iniciar'))->assertConflict();
        $this->assertFalse(Schema::hasTable('actualizacion_web_prueba'));
    }

    public function test_reconoce_una_migracion_registrada_si_se_perdio_la_respuesta(): void
    {
        $inicio = $this->iniciar();
        $this->avanzar($inicio);
        $ruta = $this->directorio.'/privado/estado.json';
        $estado = json_decode(file_get_contents($ruta), true);
        $estado['pasos'][0]['estado'] = 'ejecutando';
        file_put_contents($ruta, json_encode($estado));
        $this->getJson(route('actualizaciones.estado'))->assertOk()
            ->assertJsonPath('bloqueado', false)->assertJsonPath('pasos.0.estado', 'completado');
        $this->assertSame(1, DB::table('actualizacion_web_prueba')->count());
    }

    public function test_no_reintenta_una_migracion_que_fallo_tras_aplicar_ddl(): void
    {
        $this->migration('2026_12_05_900001_crear_prueba', <<<'PHP'
return new class extends \Illuminate\Database\Migrations\Migration {
    public $withinTransaction = false;
    public function up(): void {
        \Illuminate\Support\Facades\Schema::create('actualizacion_web_prueba', function ($tabla) { $tabla->id(); });
        throw new \RuntimeException('Detalle sensible que no debe salir');
    }
};
PHP);
        $estado = $this->avanzar($this->iniciar());
        $this->assertTrue($estado['bloqueado']);
        $this->assertSame('error', $estado['pasos'][0]['estado']);
        $this->assertStringNotContainsString('Detalle sensible', json_encode($estado));
        $this->assertTrue(Schema::hasTable('actualizacion_web_prueba'));
        $this->postJson(route('actualizaciones.iniciar'))->assertConflict();
    }

    public function test_un_error_de_cache_se_puede_reanudar_sin_repetir_migraciones(): void
    {
        Artisan::shouldReceive('call')->with('config:cache')->twice()->andReturn(1, 0);
        $estado = $this->avanzar($this->avanzar($this->iniciar()));
        $estado = $this->avanzar($estado);
        $this->assertFalse($estado['bloqueado']);
        $this->assertSame('error', $estado['pasos'][2]['estado']);
        $estado = $this->avanzar($this->iniciar());
        $this->assertSame('completado', $estado['pasos'][2]['estado']);
        $this->assertSame(1, DB::table('actualizacion_web_prueba')->count());
    }
}
