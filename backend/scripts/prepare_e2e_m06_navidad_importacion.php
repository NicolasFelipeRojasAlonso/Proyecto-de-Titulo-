<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m06_navidad_importacion_e2e.sqlite';
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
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
Tests\Support\M06InviernoEscenario::padronDosIncluidosUnExcluido();
Tests\Support\ComprobantePrivadoFactory::guardar(9601);

if (Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'BASE_NAVIDAD_COMUN')->doesntExist()) {
    $baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'BASE_NAVIDAD_COMUN',
        'clase' => 'BASE',
        'esquema_codigo' => 'BASE_GRADO',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vBase = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $baseId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 2,
        'datos' => json_encode([
            'concepto' => 'Base común Navidad demo',
            'base_clp' => 401_004,
            'moneda' => 'CLP',
            'periodo_inicio' => '2026-01-01',
            'periodo_fin_exclusivo' => '2027-01-01',
            'fuente_ref' => 'PV-NAV-SINT',
        ], JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
        'regla_id' => $baseId,
        'version_id' => $vBase,
        'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR',
        'creada_at' => now(),
    ]);

    $navId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'NAVIDAD',
        'clase' => 'BENEFICIO',
        'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vNav = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $navId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 2,
        'datos' => json_encode([
            'modalidad' => 'MASIVO',
            'etiqueta' => 'Bono Navidad',
            'calculo' => [
                'metodo' => 'PORCENTAJE_BASE',
                'tasa_pct' => '12.5000',
                'base_codigo' => 'BASE_NAVIDAD_COMUN',
                'redondeo_codigo' => 'HALF_UP',
            ],
        ], JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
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
}

$fixtureDir = $root.'/tests/fixtures/m06';
if (! is_dir($fixtureDir)) {
    mkdir($fixtureDir, 0775, true);
}
$valido = $fixtureDir.'/navidad_valido.xlsx';
$errores = $fixtureDir.'/navidad_errores.xlsx';
Tests\Support\BonosNavidadXlsxFactory::crear($valido, Tests\Support\BonosNavidadXlsxFactory::filasValidasDosSocios());
Tests\Support\BonosNavidadXlsxFactory::crear($errores, [
    ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5'],
    ['nombre' => 'Elena', 'apellidos' => 'Vargas', 'run' => '12.345.678-5'],
]);

copy($snapshot, $target);
file_put_contents($root.'/database/.e2e_m06_navidad_importacion_meta.json', json_encode([
    'sqlite' => $target,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'respaldo_documento_id' => 9601,
    'xlsx_valido' => $valido,
    'xlsx_errores' => $errores,
    'hash_navidad_valido' => hash_file('sha256', $valido),
    'perfil_codigo' => 'NAVIDAD_LOTE_SYNTH',
    'perfil_version' => 1,
    'pendiente_homologacion_excel_productivo' => true,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "E2E_M06_NAVIDAD_IMPORTACION_PREPARE_OK\n";