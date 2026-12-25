<?php

declare(strict_types=1);

// Datos ficticios adicionales para las capturas del manual EA3 (nómina de bonos y aportes).
// Modifica la base demo: usar SOLO sobre una copia aislada del proyecto, nunca sobre datos reales.
// Uso: php sembrar-datos-manual-ea3.php /ruta/copia/backend  (tras prepare_demo_municipal_sqlite.php)

$root = isset($argv[1]) ? rtrim((string) realpath($argv[1]), '/') : '';
if ($root === '' || ! str_starts_with($root, '/tmp/') || ! is_file($root.'/database/demo_municipal_peralillo.sqlite')) {
    fwrite(STDERR, "Indique el backend de una copia bajo /tmp con la demo municipal preparada.\n");
    exit(2);
}
$sqlite = $root.'/database/demo_municipal_peralillo.sqlite';
putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
putenv('APP_ENV=local');
chdir($root);

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$runs = [
    'maria.venegas@peralillo.demo' => ['12.345.678-5', '2025-03-01'],
    'elena.vargas@ejemplo.cl' => ['15.482.913-K', '2025-01-01'],
    'rodrigo.torres@peralillo.demo' => ['16.207.354-0', null],
    'nuevo.socio@ejemplo.cl' => ['17.893.142-3', null],
];
foreach ($runs as $email => [$run, $ingreso]) {
    $s = App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', $email))->firstOrFail();
    $s->run = $run;
    if ($ingreso) {
        $s->fecha_ingreso = $ingreso;
    }
    $s->save();
}

Tests\Support\M06InviernoEscenario::padronDosIncluidosUnExcluido();
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(100);
Tests\Support\ComprobantePrivadoFactory::guardar(9600);

DB::table('periodos_aporte')->insertOrIgnore([
    'periodo' => '2026-08-01', 'version_vigente' => 0, 'created_at' => now(), 'updated_at' => now(),
]);

$publicar = function (string $codigo, string $clase, string $esquema, array $datos): void {
    if (DB::table('reglas_configuracion')->where('codigo', $codigo)->exists()) {
        return;
    }
    $regla = DB::table('reglas_configuracion')->insertGetId([
        'codigo' => $codigo, 'clase' => $clase, 'esquema_codigo' => $esquema,
        'revision_agenda' => 0, 'creado_at' => now('UTC'),
    ]);
    $version = DB::table('configuracion_versiones')->insertGetId([
        'regla_id' => $regla, 'numero' => 1, 'estado' => 'PUBLICADA', 'revision' => 2,
        'datos' => json_encode($datos, JSON_THROW_ON_ERROR),
        'publicado_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('configuracion_programaciones')->insert([
        'regla_id' => $regla, 'version_id' => $version, 'fecha_desde' => '2026-01-01',
        'tipo' => 'ACTIVAR', 'creada_at' => now(),
    ]);
};
$publicar('BASE_INVIERNO_COMUN', 'BASE', 'BASE_GRADO', [
    'concepto' => 'Base común invierno demo', 'base_clp' => 334_173, 'moneda' => 'CLP',
    'periodo_inicio' => '2026-01-01', 'periodo_fin_exclusivo' => '2027-01-01', 'fuente_ref' => 'PV-04-SINT',
]);
$publicar('INVIERNO', 'BENEFICIO', 'BENEFICIO_PORCENTAJE', [
    'modalidad' => 'MASIVO', 'etiqueta' => 'Bono Invierno',
    'calculo' => [
        'metodo' => 'PORCENTAJE_BASE', 'tasa_pct' => '15.0000',
        'base_codigo' => 'BASE_INVIERNO_COMUN', 'redondeo_codigo' => 'HALF_UP',
    ],
]);

Storage::disk('local')->put('private/aportes/bases/9200.json', json_encode([
    'criterio_corte' => '2026-10-31',
    'registros' => [
        ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 900_000],
        ['run' => '15.482.913-K', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 750_000],
        ['run' => '16.207.354-0', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 650_000],
    ],
], JSON_THROW_ON_ERROR));

$xlsx = function (string $ruta, array $filas): void {
    Tests\Support\NominaXlsxFactory::crear($ruta, $filas);
};
$correctas = [
    ['47', 'María', 'Venegas', '12.345.678-5', 36_000, '2026-11-30'],
    ['47', 'Elena', 'Vargas', '15.482.913-K', 30_000, '2026-11-30'],
    ['47', 'Rodrigo', 'Torres', '16.207.354-0', 20_000, '2026-11-30'],
    ['12', 'Andrés', 'Vega', '18.765.432-7', 5_000, '2026-11-30'],
];
$conError = $correctas;
$conError[1][3] = '15.482.913-1';
$xlsx('/tmp/ea3-nomina-con-error.xlsx', $conError);
$xlsx('/tmp/ea3-nomina-noviembre-2026.xlsx', $correctas);

echo "SEED_EA3_OK\n";
