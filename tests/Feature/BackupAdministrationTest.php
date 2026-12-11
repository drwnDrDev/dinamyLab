<?php

use App\Models\EventoActividad;
use App\Models\User;
use App\Services\RespaldarBaseDeDatos;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->backupTestPath = sys_get_temp_dir().'/dinamylab-backup-admin-'.Str::uuid();
    File::makeDirectory($this->backupTestPath, 0700, true);
    $this->backupDirectory = $this->backupTestPath.'/backups';
    $client = $this->backupTestPath.'/mysqldump';
    file_put_contents($client, '#!'.PHP_BINARY."\n<?php\necho \"CREATE TABLE prueba (id INT);\\n\";");
    chmod($client, 0700);

    config([
        'backups.path' => $this->backupDirectory,
        'backups.binary' => $client,
        'backups.timeout' => 10,
        'backups.retention_days' => 14,
        'instancias.actual' => 'laboratorio',
        'instancias.hosts' => [],
    ]);

    // Solo la configuración del exportador es MySQL. Usuarios, roles y auditoría
    // siguen usando la base SQLite en memoria, sin conexión a la BD del entorno.
    $this->backupConnection = new MySqlConnection(fn () => throw new RuntimeException('No abrir una conexión MySQL en estas pruebas.'), config: [
        'driver' => 'mysql', 'host' => 'db', 'port' => 3306,
        'database' => 'laboratorio', 'username' => 'backup_user', 'password' => 'secreto',
    ]);
    $originalManager = DB::getFacadeRoot();
    $manager = Mockery::mock($originalManager);
    $manager->shouldReceive('connection')->withAnyArgs()->andReturnUsing(
        fn (...$args) => $args === [] ? $this->backupConnection : $originalManager->connection(...$args)
    );
    DB::swap($manager);

    Role::findOrCreate('admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->crearCopia = fn () => app(RespaldarBaseDeDatos::class)->ejecutar();
});

afterEach(function () {
    File::deleteDirectory($this->backupTestPath);
});

test('todas las acciones de respaldo requieren autenticación', function () {
    $this->get(route('backups.index'))->assertRedirect('/login');
    $this->post(route('backups.store'))->assertRedirect('/login');
    $this->get(route('backups.download', 'copia.sql.gz'))->assertRedirect('/login');
    $this->delete(route('backups.destroy', 'copia.sql.gz'))->assertRedirect('/login');
    expect(is_dir($this->backupDirectory))->toBeFalse();
});

test('los otros perfiles no pueden administrar ni descargar respaldos', function (string $rol) {
    Role::findOrCreate($rol, 'web');
    $usuario = User::factory()->create();
    $usuario->assignRole($rol);
    $path = ($this->crearCopia)();
    $nombre = basename($path);

    $this->actingAs($usuario)->get(route('backups.index'))->assertForbidden();
    $this->post(route('backups.store'))->assertForbidden();
    $this->get(route('backups.download', $nombre))->assertForbidden();
    $this->delete(route('backups.destroy', $nombre))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk()->assertDontSee('href="'.route('backups.index').'"', false);
    expect(file_exists($path))->toBeTrue();
    expect(glob($this->backupDirectory.'/*.sql.gz'))->toHaveCount(1);
    $this->assertDatabaseCount('eventos_actividad', 0);
})->with(['agente', 'prestador', 'contable', 'paciente']);

test('el administrador consulta el estado vacío y el acceso desde el menú', function () {
    $this->actingAs($this->admin)->get(route('backups.index'))
        ->assertOk()->assertSee('Aún no hay copias de seguridad disponibles.')
        ->assertSee('Crear copia de seguridad')
        ->assertSee('href="'.route('backups.index').'"', false)
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('el perfil del administrador enlaza la gestión de copias', function () {
    $this->actingAs($this->admin)->get(route('profile.edit'))
        ->assertOk()->assertSee('Administrar copias de seguridad')
        ->assertSee('href="'.route('backups.index').'"', false);
});

test('crea descarga y elimina un respaldo privado con auditoría', function () {
    config(['backups.enabled' => false]);
    $this->actingAs($this->admin)->post(route('backups.store'))
        ->assertRedirect(route('backups.index'))->assertSessionHas('success');
    $path = glob($this->backupDirectory.'/*.sql.gz')[0];
    $nombre = basename($path);

    $this->get(route('backups.index'))->assertOk()->assertSee($nombre)->assertSee('La programación automática está desactivada.');
    $download = $this->get(route('backups.download', $nombre));
    $download->assertOk()->assertDownload($nombre)
        ->assertHeader('Content-Type', 'application/gzip')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($download->baseResponse->getFile()->getPathname())->toBe($path);
    expect(gzdecode(file_get_contents($path)))->toContain('CREATE TABLE prueba');
    expect(fileperms($path) & 0777)->toBe(0600);

    $this->delete(route('backups.destroy', $nombre))
        ->assertRedirect(route('backups.index'))->assertSessionHas('success');
    expect(file_exists($path))->toBeFalse();
    expect(EventoActividad::orderBy('id')->pluck('evento')->all())
        ->toBe(['backup.creado', 'backup.descargado', 'backup.eliminado']);
    foreach (EventoActividad::all() as $evento) {
        expect($evento->usuario_id)->toBe($this->admin->id);
        expect($evento->sede_id)->toBeNull();
        expect($evento->detalles)->toBe(['archivo' => $nombre]);
        expect($evento->toJson())->not->toContain('secreto', 'CREATE TABLE');
    }
    $this->get(route('backups.download', $nombre))->assertNotFound();
    $this->delete(route('backups.destroy', $nombre))->assertNotFound();
});

test('aísla las copias por instancia y conexión sin exponer temporales ni enlaces', function () {
    $path = ($this->crearCopia)();
    config(['instancias.actual' => 'otro-laboratorio']);
    $other = ($this->crearCopia)();
    config(['instancias.actual' => 'laboratorio']);
    $originalConnection = $this->backupConnection;
    $this->backupConnection = new MySqlConnection(fn () => throw new RuntimeException('No conectar MySQL.'), config: array_replace(
        $originalConnection->getConfig(), ['database' => 'otra-base']
    ));
    $otherConnection = basename(($this->crearCopia)());
    $this->backupConnection = $originalConnection;
    file_put_contents($path.'.part', 'SQL incompleto');
    file_put_contents($this->backupDirectory.'/.mysql-secreto', 'password=secreto');
    $linkName = preg_replace('/-[a-f0-9]{8}\.sql\.gz$/', '-12345678.sql.gz', basename($path));
    $outside = $this->backupTestPath.'/externo.sql.gz';
    file_put_contents($outside, 'contenido externo');
    symlink($outside, $this->backupDirectory.'/'.$linkName);

    $response = $this->actingAs($this->admin)->get(route('backups.index'));
    $response->assertOk()->assertSee(basename($path))->assertDontSee(basename($other))
        ->assertDontSee($otherConnection)->assertDontSee($linkName)
        ->assertDontSee('.mysql-secreto')->assertDontSee(basename($path).'.part');

    foreach ([basename($other), $otherConnection, $linkName, basename($path).'.part', '.mysql-secreto', 'inexistente.sql.gz'] as $nombre) {
        $this->get(route('backups.download', $nombre))->assertNotFound();
        $this->delete(route('backups.destroy', $nombre))->assertNotFound();
    }
    $service = app(RespaldarBaseDeDatos::class);
    expect($service->ruta('../backups/'.basename($path)))->toBeNull();
    expect($service->ruta('..\\'.basename($path)))->toBeNull();
    expect(file_exists($outside))->toBeTrue();
    expect(file_exists($other))->toBeTrue();
    $this->assertDatabaseCount('eventos_actividad', 0);
});

test('pagina los respaldos y muestra primero el más reciente', function () {
    $path = ($this->crearCopia)();
    for ($i = 1; $i <= 22; $i++) {
        $nombre = preg_replace('/-[a-f0-9]{8}\.sql\.gz$/', '-'.sprintf('%08x', $i).'.sql.gz', basename($path));
        copy($path, $this->backupDirectory.'/'.$nombre);
    }

    $response = $this->actingAs($this->admin)->get(route('backups.index'))->assertOk();
    expect($response->viewData('backups')->total())->toBe(23);
    expect($response->viewData('backups')->count())->toBe(20);
    expect($response->viewData('backups')->pluck('nombre')->all())
        ->toBe(app(RespaldarBaseDeDatos::class)->listar()->take(20)->pluck('nombre')->all());
    $response = $this->get(route('backups.index', ['page' => 2]))->assertOk();
    expect($response->viewData('backups')->count())->toBe(3);
});

test('los fallos no revelan detalles internos ni eliminan copias anteriores', function () {
    $path = ($this->crearCopia)();
    config(['backups.binary' => '/ruta/privada/cliente-inexistente']);
    $this->actingAs($this->admin)->post(route('backups.store'))->assertRedirect(route('backups.index'))
        ->assertSessionHas('error');
    $this->get(route('backups.index'))->assertOk()->assertSee('No se pudo crear la copia.')
        ->assertDontSee('/ruta/privada')->assertDontSee('secreto');
    expect(file_exists($path))->toBeTrue();
    expect(glob($this->backupDirectory.'/*.part'))->toBe([]);
    $this->assertDatabaseCount('eventos_actividad', 0);
});

test('un hosting sin proc_open muestra la limitación y permite descargar las copias anteriores', function () {
    $path = ($this->crearCopia)();
    $service = new class extends RespaldarBaseDeDatos
    {
        protected function permiteProcesos(): bool
        {
            return false;
        }
    };
    $this->app->instance(RespaldarBaseDeDatos::class, $service);
    $respuesta = $this->actingAs($this->admin)->get(route('backups.index'))->assertOk()
        ->assertSee('El hosting tiene proc_open deshabilitado.')
        ->assertSee('phpMyAdmin')->assertSee(basename($path));
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
    $boton = (new DOMXPath($dom))->query('//form[@id="crear-backup"]//button')->item(0);
    expect($boton->hasAttribute('disabled'))->toBeTrue();
    $this->post(route('backups.store'))->assertRedirect(route('backups.index'))
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'proc_open deshabilitado'));
    expect(glob($this->backupDirectory.'/*.sql.gz'))->toBe([$path]);
    expect(glob($this->backupDirectory.'/*.part'))->toBe([]);
    $this->get(route('backups.download', basename($path)))->assertOk()->assertDownload(basename($path));
    $this->assertDatabaseMissing('eventos_actividad', ['evento' => 'backup.creado']);
});

test('un cliente ausente se explica sin mostrar su ruta privada', function () {
    config(['backups.binary' => '/ruta/privada/cliente-no-disponible']);
    $this->actingAs($this->admin)->get(route('backups.index'))->assertOk()
        ->assertSee('No se encontró un cliente mysqldump o mariadb-dump ejecutable.')
        ->assertDontSee('/ruta/privada');
    $this->post(route('backups.store'))->assertRedirect(route('backups.index'))
        ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'DB_BACKUP_BINARY') && ! str_contains($mensaje, '/ruta/privada'));
});

test('el mensaje de respaldo concurrente solo se muestra cuando el bloqueo esta ocupado', function () {
    ($this->crearCopia)();
    $bloqueo = fopen(glob($this->backupDirectory.'/*lock')[0], 'c');
    flock($bloqueo, LOCK_EX);
    try {
        $this->actingAs($this->admin)->post(route('backups.store'))->assertRedirect(route('backups.index'))
            ->assertSessionHas('error', fn ($mensaje) => str_contains($mensaje, 'Ya hay un respaldo en ejecución'));
    } finally {
        fclose($bloqueo);
    }
});

test('un destino público falla sin listar ni entregar archivos', function () {
    config(['backups.path' => public_path()]);
    $this->actingAs($this->admin)->get(route('backups.index'))->assertOk()
        ->assertSee('No se pudieron consultar las copias.')
        ->assertDontSee(public_path());
    $this->get(route('backups.download', 'archivo.sql.gz'))->assertStatus(503);
});
