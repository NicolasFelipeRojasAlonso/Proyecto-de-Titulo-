<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m05_m06_vacaciones_e2e.sqlite';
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

if (Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'GRADO_15')->doesntExist()) {
    $baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'GRADO_15',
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
            'concepto' => 'Grado 15 demo Vacaciones',
            'base_clp' => 401_004,
            'moneda' => 'CLP',
            'periodo_inicio' => '2026-01-01',
            'periodo_fin_exclusivo' => '2027-01-01',
            'fuente_ref' => 'PV-VAC-SINT',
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
    $vacId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'VACACIONES',
        'clase' => 'BENEFICIO',
        'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vVac = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $vacId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 2,
        'datos' => json_encode([
            'modalidad' => 'INDIVIDUAL',
            'etiqueta' => 'Vacaciones',
            'calculo' => [
                'metodo' => 'PORCENTAJE_BASE',
                'tasa_pct' => '15.0000',
                'base_codigo' => 'GRADO_15',
                'redondeo_codigo' => 'HALF_UP',
            ],
        ], JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
        'regla_id' => $vacId,
        'version_id' => $vVac,
        'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR',
        'creada_at' => now(),
    ]);
}

$elenaId = (int) App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->value('id');
$andresId = (int) App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'andres.masivo@ejemplo.cl'))->value('id');

Tests\Support\ComprobantePrivadoFactory::decretoVacaciones(
    7101,
    $elenaId,
    Tests\Support\M06VacacionesEscenario::PERIODO,
    Tests\Support\M06VacacionesEscenario::DECRETO_REF,
    Tests\Support\M06VacacionesEscenario::UNIDAD,
    10,
);
Tests\Support\ComprobantePrivadoFactory::decretoVacaciones(
    7102,
    $andresId,
    Tests\Support\M06VacacionesEscenario::PERIODO,
    Tests\Support\M06VacacionesEscenario::DECRETO_REF,
    Tests\Support\M06VacacionesEscenario::UNIDAD,
    10,
);
Tests\Support\ComprobantePrivadoFactory::decretoVacaciones(
    7103,
    $elenaId,
    Tests\Support\M06VacacionesEscenario::PERIODO,
    Tests\Support\M06VacacionesEscenario::DECRETO_REF,
    Tests\Support\M06VacacionesEscenario::UNIDAD,
    9,
);
Tests\Support\ComprobantePrivadoFactory::guardar(7200);

$fixtureDir = $root.'/tests/fixtures/m06';
if (! is_dir($fixtureDir)) {
    mkdir($fixtureDir, 0775, true);
}
$xlsxElena = $fixtureDir.'/vacaciones_e2e_elena.xlsx';
Tests\Support\BonosVacacionesXlsxFactory::crear($xlsxElena, [[
    'nombre' => 'Elena',
    'apellidos' => 'Vargas',
    'run' => '12.345.678-5',
    'decreto_ref' => Tests\Support\M06VacacionesEscenario::DECRETO_REF,
    'respaldo_documento_id' => 7101,
]]);

copy($snapshot, $target);
file_put_contents($root.'/database/.e2e_m05_m06_vacaciones_meta.json', json_encode([
    'sqlite' => $target,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'respaldo_liquidacion_id' => 7200,
    'respaldo_decreto_elena' => 7101,
    'decreto_ref' => Tests\Support\M06VacacionesEscenario::DECRETO_REF,
    'periodo_clave' => Tests\Support\M06VacacionesEscenario::PERIODO,
    'socio_elena_id' => $elenaId,
    'xlsx_elena' => $xlsxElena,
    'hash_xlsx_elena' => hash_file('sha256', $xlsxElena),
    'importe_esperado_clp' => 60_151,
    'pendiente_homologacion_excel' => true,
    'pendiente_unidad_productiva_otorgamiento' => true,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "E2E_M05_M06_VACACIONES_PREPARE_OK\n";