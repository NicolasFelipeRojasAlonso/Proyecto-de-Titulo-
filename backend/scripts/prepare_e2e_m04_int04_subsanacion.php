<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m04_int04_subsanacion_e2e.sqlite';
@unlink($sqlite);

putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
putenv('APP_ENV=local');

chdir($root);
passthru('php artisan migrate:fresh --force', $code);
if ($code !== 0) {
    exit(1);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);

Illuminate\Support\Facades\Storage::fake('local');

$elena = App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
$directorio = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
$anio = (int) now()->year;

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);
$reenviar = $app->make(App\Services\Reembolso\ReenviarSolicitudReembolsoSaludService::class);

$solicitud = $crear->ejecutar(
    $elena,
    'medicamentos',
    now()->subDays(4)->toDateString(),
    20_000,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('receta.pdf', 50)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta.pdf', 50)],
    ],
);

$workflow->observar($solicitud, $directorio, 'Falta detalle en boleta para E2E INT-04.');

$evidencia = (int) config('bienestar.m04.pv10_evidencia_declaracion_id');
$reenviar->ejecutar(
    $elena,
    $solicitud->folio,
    25_000,
    1,
    $evidencia,
    true,
    [
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta2.pdf', 50)],
    ],
    'e2e-int04-reenvio',
);

$workflow->aprobar($solicitud->fresh(['socio']), $directorio, 23_000);

$pago = $app->make(App\Services\Reembolso\RegistrarPagoReembolsoSaludService::class);
$pago->ejecutar(
    $solicitud->fresh(['socio', 'pago']),
    $directorio,
    'transferencia',
    'TR-E2E-INT04',
    now()->toDateString(),
    23_000,
    'e2e-int04-pago',
);

file_put_contents(
    $root.'/database/.e2e_m04_int04_subsanacion_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'anio' => $anio,
        'folio' => $solicitud->folio,
        'elena_email' => $elena->email,
        'elena_password' => 'socio123',
        'directorio_email' => $directorio->email,
        'directorio_password' => 'directorio123',
        'consumo_esperado' => 23_000,
        'reservado_esperado' => 0,
        'disponible_esperado' => 127_000,
        'evidencia_id' => $evidencia,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "E2E_M04_INT04_SUBSANACION_PREPARE_OK folio={$solicitud->folio}\n";