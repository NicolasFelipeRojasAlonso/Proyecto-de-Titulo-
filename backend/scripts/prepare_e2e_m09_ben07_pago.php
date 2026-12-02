<?php

declare(strict_types=1);

$root = dirname(__DIR__);
passthru('php '.escapeshellarg($root.'/scripts/prepare_e2e_m05_ben07_cierre.php'), $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$metaBase = json_decode((string) file_get_contents($root.'/database/.e2e_m05_ben07_cierre_meta.json'), true, 512, JSON_THROW_ON_ERROR);
$_ENV['DB_DATABASE'] = $metaBase['sqlite'];
$_SERVER['DB_DATABASE'] = $metaBase['sqlite'];
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$metaBase['sqlite']);
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $metaBase['sqlite']);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Tests\Support\ComprobantePrivadoFactory::guardar(9510);

$metaPath = $root.'/database/.e2e_m09_ben07_pago_meta.json';
$ben07Meta = $metaBase;
file_put_contents(
    $metaPath,
    json_encode(array_merge($ben07Meta, [
        'm09_pago_tercero_synth' => true,
        'huella_run_esperada' => '6789',
        'comprobante_documento_id' => 9510,
    ]), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M09_BEN07_PAGO_PREPARE_OK\n";
echo "meta={$metaPath}\n";