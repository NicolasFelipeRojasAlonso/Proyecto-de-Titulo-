<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m04_reserva_cupo_e2e.sqlite';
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
$socio = $elena->socio;
$anio = (int) now()->year;

App\Models\CupoMovimiento::query()->create([
    'socio_id' => $socio->id,
    'anio' => $anio,
    'concepto' => 'Consumo E2E RN07',
    'monto' => 120_000,
    'saldo_resultante' => 30_000,
]);

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);

$solicitud = $crear->ejecutar(
    $elena,
    'medicamentos',
    now()->subDays(4)->toDateString(),
    35_000,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('receta.pdf', 50)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta.pdf', 50)],
    ],
    true,
    30_000,
);

$workflow->aprobar($solicitud, $directorio, 23_000);
$workflow->registrarPago($solicitud->fresh(['socio']), $directorio, 'transferencia', 'TR-E2E-M04', now()->toDateString(), 23_000);

file_put_contents(
    $root.'/database/.e2e_m04_reserva_cupo_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'anio' => $anio,
        'elena_email' => $elena->email,
        'elena_password' => 'socio123',
        'disponible_esperado' => 7_000,
        'consumo_esperado' => 143_000,
        'reservado_esperado' => 0,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "E2E_M04_RESERVA_CUPO_PREPARE_OK\n";