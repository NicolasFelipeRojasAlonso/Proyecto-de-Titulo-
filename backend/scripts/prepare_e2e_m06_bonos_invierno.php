<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m06_bonos_invierno_e2e.sqlite';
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

App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->update(['fecha_ingreso' => '2025-01-01']);
App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->update(['fecha_ingreso' => '2026-05-01']);

Tests\Support\ComprobantePrivadoFactory::guardar(9600);

if (Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'BASE_INVIERNO_COMUN')->doesntExist()) {
    $baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'BASE_INVIERNO_COMUN',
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
            'concepto' => 'Base común invierno demo',
            'base_clp' => 334_173,
            'moneda' => 'CLP',
            'periodo_inicio' => '2026-01-01',
            'periodo_fin_exclusivo' => '2027-01-01',
            'fuente_ref' => 'PV-04-SINT',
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

    $invId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'INVIERNO',
        'clase' => 'BENEFICIO',
        'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        'revision_agenda' => 0,
        'creado_at' => now('UTC'),
    ]);
    $vInv = Illuminate\Support\Facades\DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $invId,
        'numero' => 1,
        'estado' => 'PUBLICADA',
        'revision' => 2,
        'datos' => json_encode([
            'modalidad' => 'MASIVO',
            'etiqueta' => 'Bono Invierno',
            'calculo' => [
                'metodo' => 'PORCENTAJE_BASE',
                'tasa_pct' => '15.0000',
                'base_codigo' => 'BASE_INVIERNO_COMUN',
                'redondeo_codigo' => 'HALF_UP',
            ],
        ], JSON_THROW_ON_ERROR),
        'publicado_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
        'regla_id' => $invId,
        'version_id' => $vInv,
        'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR',
        'creada_at' => now(),
    ]);
}

copy($snapshot, $target);
file_put_contents($root.'/database/.e2e_m06_bonos_invierno_meta.json', json_encode([
    'sqlite' => $target,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'respaldo_documento_id' => 9600,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "E2E_M06_BONOS_INVIERNO_PREPARE_OK\n";