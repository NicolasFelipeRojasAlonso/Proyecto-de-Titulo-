<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m09_beneficio_pago_e2e.sqlite';
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$_ENV['DB_DATABASE'] = $snapshot;
$_SERVER['DB_DATABASE'] = $snapshot;
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$snapshot);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $snapshot);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(100);

$socioUser = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$socio = App\Models\Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
$socio->update(['fecha_habilitacion_beneficios' => '2025-01-01']);

App\Models\CargaFamiliar::query()->updateOrCreate(
    ['socio_id' => $socio->id, 'run' => '22.222.222-2'],
    ['nombre' => 'Hija E2E', 'estado' => 'vigente'],
);
$cargaId = (int) App\Models\CargaFamiliar::query()->where('socio_id', $socio->id)->where('run', '22.222.222-2')->value('id');
if (! Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->exists()) {
    Illuminate\Support\Facades\DB::table('carga_familiar_vigencias')->insert([
        'carga_id' => $cargaId,
        'desde' => '2020-01-01',
        'hasta_exclusivo' => null,
        'fuente' => 'M03_SYNTH',
        'resolucion_ref' => 'RES-E2E-NAC',
        'identidad_version_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

Tests\Support\ComprobantePrivadoFactory::guardar(9500, ['orden_beneficio' => true]);

$admin = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
Laravel\Sanctum\Sanctum::actingAs($admin);

$baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'BASE_NACIMIENTO',
    'clase' => 'BASE',
    'esquema_codigo' => 'BASE_GRADO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vBase = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $baseId,
    'numero' => 1,
    'estado' => 'BORRADOR',
    'revision' => 1,
    'datos' => json_encode([
        'concepto' => 'Base nacimiento E2E',
        'base_clp' => 400_000,
        'moneda' => 'CLP',
        'periodo_inicio' => '2026-01-01',
        'periodo_fin_exclusivo' => '2027-01-01',
        'fuente_ref' => 'E2E',
    ], JSON_THROW_ON_ERROR),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_versiones')->where('id', $vBase)->update(['estado' => 'PUBLICADA', 'publicado_at' => now()]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $baseId,
    'version_id' => $vBase,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

$navId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
    'codigo' => 'NACIMIENTO',
    'clase' => 'BENEFICIO',
    'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
    'revision_agenda' => 0,
    'creado_at' => now('UTC'),
]);
$vNav = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
    'regla_id' => $navId,
    'numero' => 1,
    'estado' => 'PUBLICADA',
    'revision' => 1,
    'datos' => json_encode([
        'modalidad' => 'INDIVIDUAL',
        'etiqueta' => 'Nacimiento',
        'calculo' => [
            'metodo' => 'PORCENTAJE_BASE',
            'tasa_pct' => '20.0000',
            'base_codigo' => 'BASE_NACIMIENTO',
            'redondeo_codigo' => 'HALF_UP',
        ],
        'requisitos_documento' => ['certificado_nacimiento'],
        'requiere_carga' => true,
    ], JSON_THROW_ON_ERROR),
    'created_at' => now(),
    'updated_at' => now(),
]);
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $navId,
    'version_id' => $vNav,
    'fecha_desde' => '2026-01-01',
    'tipo' => 'ACTIVAR',
    'creada_at' => now(),
]);

copy($snapshot, $target);

$metaPath = $root.'/database/.e2e_m09_beneficio_pago_meta.json';
file_put_contents(
    $metaPath,
    json_encode([
        'sqlite' => $target,
        'snapshot' => $snapshot,
        'comprobante_documento_id' => 9500,
        'socio_email' => 'elena.vargas@ejemplo.cl',
        'socio_password' => 'socio123',
        'otro_socio_email' => 'nuevo.socio@ejemplo.cl',
        'directorio_email' => 'directorio@peralillo.demo',
        'directorio_password' => 'directorio123',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M09_BENEFICIO_PAGO_PREPARE_OK\n";
echo "database.sqlite={$target}\n";