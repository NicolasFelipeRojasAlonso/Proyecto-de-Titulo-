<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m05_beneficios.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$target);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $target);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$cierreFecha = '2026-12-01';
$navRow = Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'NAVIDAD')->first();
if ($navRow !== null) {
    $navId = (int) $navRow->id;
    $tieneCierre = Illuminate\Support\Facades\DB::table('configuracion_programaciones')
        ->where('regla_id', $navId)
        ->whereNull('cancelada_at')
        ->where('tipo', 'CERRAR')
        ->where('fecha_desde', $cierreFecha)
        ->exists();
    if ($tieneCierre) {
        $snapshot = $root.'/database/m05_beneficios_e2e.sqlite';
        copy($target, $snapshot);
        echo "E2E_M05_BEN01_CATALOGO_PREPARE_OK navidad_cerrada=CERRAR nacimiento_vigente=ok sqlite=".realpath($target)."\n";
        exit(0);
    }
} else {
    $navId = null;
}

$admin = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

if ($navId === null) {
    $baseId = Illuminate\Support\Facades\DB::table('reglas_configuracion')->insertGetId([
        'codigo' => 'BASE_NAVIDAD_BEN01',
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
            'concepto' => 'Base navidad BEN-01 E2E',
            'base_clp' => 50_000,
            'moneda' => 'CLP',
            'periodo_inicio' => '2026-01-01',
            'periodo_fin_exclusivo' => '2027-01-01',
            'fuente_ref' => 'E2E-BEN01',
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
            'etiqueta' => 'Navidad',
            'calculo' => [
                'metodo' => 'PORCENTAJE_BASE',
                'tasa_pct' => '8.0000',
                'base_codigo' => 'BASE_NAVIDAD_BEN01',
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

$regla = Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('id', $navId)->first();
$revision = (int) $regla->revision_agenda;
Illuminate\Support\Facades\DB::table('configuracion_programaciones')->insert([
    'regla_id' => $navId,
    'version_id' => null,
    'fecha_desde' => $cierreFecha,
    'tipo' => 'CERRAR',
    'dia_habilitado' => $cierreFecha,
    'creada_at' => now(),
    'actor_id' => $admin->id,
    'evidencia_id' => 100,
    'causal' => 'BEN-01 E2E cierre navidad',
]);
Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('id', $navId)->update([
    'revision_agenda' => $revision + 1,
]);

$snapshot = $root.'/database/m05_beneficios_e2e.sqlite';
copy($target, $snapshot);

echo "E2E_M05_BEN01_CATALOGO_PREPARE_OK navidad_cerrada=CERRAR nacimiento_vigente=ok sqlite=".realpath($target)."\n";