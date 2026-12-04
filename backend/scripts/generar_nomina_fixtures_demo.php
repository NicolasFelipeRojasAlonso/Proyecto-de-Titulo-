<?php

/**
 * Genera XLSX de demostración para la vista Aportes (perfil PERALILLO_RRHH_SYNTH v1).
 *
 * Uso: php scripts/generar_nomina_fixtures_demo.php
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Tests\Support\NominaXlsxFactory;

$destino = __DIR__.'/../tests/fixtures/aportes/demo';
if (! is_dir($destino) && ! mkdir($destino, 0755, true) && ! is_dir($destino)) {
    fwrite(STDERR, "No se pudo crear {$destino}\n");
    exit(1);
}

$valida = $destino.'/nomina_valida_demo.xlsx';
$duplicada = $destino.'/nomina_run_duplicado_demo.xlsx';

NominaXlsxFactory::crear($valida, [NominaXlsxFactory::filaValida('12.345.678-5', 15_000, '2025-11-15')]);

NominaXlsxFactory::crear($duplicada, [
    NominaXlsxFactory::filaValida('12.345.678-5', 15_000, '2025-11-15'),
    NominaXlsxFactory::filaValida('123456785', 12_000, '2025-11-16'),
]);

echo "Generados:\n";
echo "  {$valida}\n";
echo "  {$duplicada}\n";
echo "\nPeríodo sugerido en la pantalla: 2025-11\n";
echo "Socio de prueba: Elena Vargas con RUN 12.345.678-5 (asegúrelo en BD demo).\n";