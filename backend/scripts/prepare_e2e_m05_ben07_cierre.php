<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m05_beneficios.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$metaBase = $root.'/database/.e2e_m05_beneficios_meta.json';
$baseMeta = json_decode((string) file_get_contents($metaBase), true, 512, JSON_THROW_ON_ERROR);

$_ENV['DB_DATABASE'] = $baseMeta['sqlite'];
$_SERVER['DB_DATABASE'] = $baseMeta['sqlite'];
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$baseMeta['sqlite']);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $baseMeta['sqlite']);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$nuevo = App\Models\User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
$socioNuevo = App\Models\Socio::query()->where('user_id', $nuevo->id)->firstOrFail();
$socioNuevo->update([
    'fecha_habilitacion_beneficios' => '2025-01-01',
    'fecha_ingreso' => '2020-01-01',
    'fecha_cese' => null,
]);

$elena = App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
$elena->update([
    'fecha_habilitacion_beneficios' => '2025-01-01',
    'fecha_ingreso' => '2020-01-01',
    'fecha_cese' => null,
]);

Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(1041);

$metaPath = $root.'/database/.e2e_m05_ben07_cierre_meta.json';
file_put_contents(
    $metaPath,
    json_encode(array_merge($baseMeta, [
        'causante_sin_verificar_socio_id' => (int) $socioNuevo->id,
        'causante_con_verificado_socio_id' => (int) $elena->id,
        'tercero_run_secreto' => '12.345.678-9',
        'tercero_nombre_secreto' => 'Herederos Unión E2E',
        'importe_aprobado_clp' => 200_000,
    ]), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M05_BEN07_CIERRE_PREPARE_OK\n";
echo "meta={$metaPath}\n";