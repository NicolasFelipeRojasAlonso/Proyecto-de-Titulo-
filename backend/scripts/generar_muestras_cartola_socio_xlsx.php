<?php

declare(strict_types=1);

/**
 * Genera XLSX de muestra CARTOLA_SOCIO (revisión manual del diseño institucional).
 * Uso: cd backend && php scripts/generar_muestras_cartola_socio_xlsx.php
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Models\User;
use App\Services\M13\GenerarXlsxCartolaSocioService;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Support\Facades\Artisan;

if (! \Illuminate\Support\Facades\Schema::hasTable('socios')) {
    Artisan::call('migrate', ['--force' => true]);
}
if (Socio::query()->count() < 1) {
    (new DemoBienestarSeeder)->run();
}

$destino = $root.'/storage/app/muestras_cartola_socio';
if (! is_dir($destino)) {
    mkdir($destino, 0755, true);
}

$generador = app(GenerarXlsxCartolaSocioService::class);
$elena = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()->socio;

$vacio = new ReporteSocioSolicitud([
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => 2099,
    'secciones' => ['salud', 'aportes'],
    'parametros' => [],
]);
$rutaVacio = $destino.'/cartola_socio_sin_movimientos_2099.xlsx';
$generador->generarYGuardar($vacio, $elena, $rutaVacio);
echo "MUESTRA_OK sin_movimientos={$rutaVacio}\n";

$maria = User::query()->where('email', 'maria.rechazo@ejemplo.cl')->first();
$socioConDatos = $maria?->socio ?? $elena;
$anio = (int) date('Y');
$conDatos = new ReporteSocioSolicitud([
    'tipo' => 'CARTOLA_SOCIO',
    'anio' => $anio,
    'secciones' => ['salud', 'aportes'],
    'parametros' => [],
]);
$rutaDatos = $destino.'/cartola_socio_con_datos_'.$anio.'.xlsx';
$generador->generarYGuardar($conDatos, $socioConDatos, $rutaDatos);
echo "MUESTRA_OK con_datos={$rutaDatos}\n";