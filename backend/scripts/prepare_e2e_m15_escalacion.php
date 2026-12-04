<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root.'/scripts/prepare_e2e_m15_antiguedad.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Artisan::call('m15:evaluar-escalaciones-antiguedad');

$meta = json_decode(file_get_contents($root.'/database/.e2e_m15_antiguedad_meta.json'), true, 512, JSON_THROW_ON_ERROR);
$meta['escalacion_ejecutada'] = true;
file_put_contents($root.'/database/.e2e_m15_escalacion_meta.json', json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "PREPARE_M15_ESCALACION_OK folio={$meta['folio_salud']}\n";