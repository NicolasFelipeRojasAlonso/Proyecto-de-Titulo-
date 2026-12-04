<?php

declare(strict_types=1);

$root = dirname(__DIR__);
putenv('DB_CONNECTION=sqlite');
$meta = json_decode((string) file_get_contents($root.'/database/.e2e_m03_vig10_legado_meta.json'), true, 512, JSON_THROW_ON_ERROR);
putenv('DB_DATABASE='.$meta['sqlite']);
chdir($root);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Config::set('bienestar.m03.pv10_backfill_sintetico', true);

$inventario = $app->make(App\Services\M03\M03InventarioLegadoCargasService::class)->inventariar();
$backfill = $app->make(App\Services\M03\M03BackfillCargasLegadoService::class);

$h0 = $backfill->huellaEstado();
$r1 = $backfill->ejecutar(1);
$h1 = $backfill->huellaEstado();
$r2 = $backfill->ejecutar(2);
$h2 = $backfill->huellaEstado();

if ($h1 !== $h2) {
    fwrite(STDERR, "VERIFY_M03_VIG10_FAIL huella_pasada1_vs_2\n");
    exit(1);
}

$idOk = true;
foreach ($h0['cargas'] as $i => $fila) {
    if ((int) $fila['id'] !== (int) $h2['cargas'][$i]['id']) {
        $idOk = false;
    }
}
if (! $idOk) {
    fwrite(STDERR, "VERIFY_M03_VIG10_FAIL ids_no_preservados\n");
    exit(1);
}

echo "VERIFY_M03_VIG10_OK motor=sqlite+artisan+m03:backfill-cargas-legado\n";
echo 'inventario='.json_encode($inventario, JSON_THROW_ON_ERROR)."\n";
echo 'conteos_pasada_1='.json_encode($r1['conteos'], JSON_THROW_ON_ERROR)."\n";
echo 'conteos_pasada_2='.json_encode($r2['conteos'], JSON_THROW_ON_ERROR)."\n";