<?php

declare(strict_types=1);

/**
 * Siembra mínima para E2E historial (período 2026-09). Ejecutar con APP_ENV=local/testing.
 */
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$status = \Illuminate\Support\Facades\Artisan::call('test', [
    '--filter' => 'con_09_historial_conserva_snapshot',
]);
if ($status !== 0) {
    fwrite(STDERR, "Seed vía test falló.\n".\Illuminate\Support\Facades\Artisan::output());
    exit(1);
}
echo "E2E_HISTORIAL_SEED_OK\n";