<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m03_vigencia.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$meta = json_decode((string) file_get_contents($root.'/database/.e2e_m03_vigencia_meta.json'), true, 512, JSON_THROW_ON_ERROR);
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$meta['sqlite']);
putenv('M03_PV06_RECTIFICACION_RUN_SYNTH=1');

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Config::set('bienestar.m03.pv06_rectificacion_run_sintetica', true);

$carga = App\Models\CargaFamiliar::query()->findOrFail($meta['carga_id']);
$carga->update([
    'run' => '18.765.432-7',
    'run_normalizado' => '187654327',
    'revision_identidad' => 1,
    'es_canonica' => true,
]);

$out = array_merge($meta, [
    'run_antes' => '18.765.432-7',
    'run_despues' => '16.012.345-1',
]);
file_put_contents($root.'/database/.e2e_m03_rectificacion_run_meta.json', json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
copy($meta['sqlite'], $root.'/database/database.sqlite');

echo "E2E_M03_RECTIFICACION_RUN_PREPARE_OK carga={$carga->id}\n";