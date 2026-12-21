#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Artisan::call('db:seed', [
    '--class' => Database\Seeders\DemoClientePeralilloSeeder::class,
    '--force' => true,
]);

echo "=== Demo Municipalidad de Peralillo (seeder incremental) ===\n";
echo "Para base SQLite aislada desde cero use: php scripts/prepare_demo_municipal_sqlite.php\n\n";
echo "Clave para todas las cuentas: ".Database\Seeders\DemoClientePeralilloSeeder::CLAVE_DEMO."\n\n";
echo "COMITÉ (panel /directorio):\n";
echo "  ".Database\Seeders\DemoClientePeralilloSeeder::ADMIN_EMAIL."  → cupo 1 ADMIN_COMITE (cartola + exportación)\n";
echo "  tesoreria@peralillo.demo  → cupo 2 DIRECTIVO_REF (consulta cartola/finanzas, sin exportar reportes)\n";
echo "  directorio@peralillo.demo → misma clave; sin cupo M11 si no es el admin\n\n";
echo "SOCIOS (portal /socio):\n";
echo "  maria.venegas@peralillo.demo  → funcionaria con historial\n";
echo "  rodrigo.torres@peralillo.demo  → funcionario más nuevo\n";