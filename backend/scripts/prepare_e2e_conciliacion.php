<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Storage;

Storage::disk('local')->put(
    'private/aportes/bases/9300.json',
    json_encode([
        'criterio_corte' => '2025-11-30',
        'registros' => [
            ['run' => '12.345.678-5', 'condicion' => 'OBLIGADO', 'sueldo_base_clp' => 375000],
        ],
    ], JSON_THROW_ON_ERROR),
);

Storage::disk('local')->put(
    'private/finanzas/comprobantes/5300.json',
    json_encode(['tipo' => 'COMPROBANTE_ABONO_DEMO'], JSON_THROW_ON_ERROR),
);

echo "E2E_CONCILIACION_STORAGE_OK\n";