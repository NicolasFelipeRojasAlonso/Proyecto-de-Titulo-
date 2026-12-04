<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m10_cartola_salud_e2e.sqlite';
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
$nuevo = App\Models\User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
$directorio = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);

$solicitud = $crear->ejecutar(
    $elena,
    'medicamentos',
    now()->subDays(4)->toDateString(),
    18000,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('receta.pdf', 50)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta.pdf', 50)],
    ],
);

$workflow->aprobar($solicitud, $directorio);
$workflow->registrarPago($solicitud->fresh(['socio']), $directorio, 'cheque', '000765', now()->toDateString(), 18000);

$pago = App\Models\Pago::query()->where('solicitud_id', $solicitud->id)->firstOrFail();

file_put_contents(
    $root.'/database/.e2e_m10_cartola_salud_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'anio' => (int) now()->year,
        'movimiento_id' => $pago->cartola_movimiento_id,
        'elena_email' => $elena->email,
        'elena_password' => 'socio123',
        'nuevo_email' => $nuevo->email,
        'nuevo_password' => 'socio123',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "E2E_M10_CARTOLA_SALUD_PREPARE_OK\n";