<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/demo_municipal_peralillo.sqlite';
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

Illuminate\Support\Facades\Storage::fake('local');

$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class, '--force' => true]);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoClientePeralilloSeeder::class, '--force' => true]);

$maria = App\Models\User::query()->where('email', 'maria.venegas@peralillo.demo')->firstOrFail();
$admin = App\Models\User::query()->where('email', Database\Seeders\DemoClientePeralilloSeeder::ADMIN_EMAIL)->firstOrFail();
$socio = $maria->socio;
if ($socio === null) {
    fwrite(STDERR, "maria.venegas sin socio\n");
    exit(1);
}

$crear = $app->make(App\Services\Reembolso\CrearSolicitudReembolsoService::class);
$workflow = $app->make(App\Services\Reembolso\SolicitudWorkflowService::class);
$solicitud = $crear->ejecutar(
    $maria,
    'medicamentos',
    now()->subDays(5)->toDateString(),
    18_500,
    'fonasa',
    [
        ['tipo_requisito' => 'Receta médica', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('receta.pdf', 40)],
        ['tipo_requisito' => 'Boleta', 'archivo' => Illuminate\Http\UploadedFile::fake()->create('boleta.pdf', 40)],
    ],
);
$workflow->aprobar($solicitud, $admin, 18_500);
$workflow->registrarPago($solicitud->fresh(['socio']), $admin, 'transferencia', 'TR-DEMO-MUNI', now()->toDateString(), 18_500);

$servicio = $app->make(App\Services\M10\CartolaSaludConsultaService::class);
$anio = (int) now()->year;
$revision = $servicio->resumen($socio, $anio)['revision_cartola'];
$consumo = (int) ($servicio->resumen($socio, $anio)['salud']['consumo_neto_clp'] ?? 0);

$meta = [
    'sqlite' => $sqlite,
    'git_ref' => getenv('DEMO_MUNICIPAL_GIT_REF') ?: trim((string) shell_exec('git -C '.escapeshellarg(dirname($root)).' rev-parse HEAD 2>/dev/null')),
    'admin' => Database\Seeders\DemoClientePeralilloSeeder::ADMIN_EMAIL,
    'tesoreria' => 'tesoreria@peralillo.demo',
    'clave' => Database\Seeders\DemoClientePeralilloSeeder::CLAVE_DEMO,
    'socio_id' => (int) $socio->id,
    'socio_email' => 'maria.venegas@peralillo.demo',
    'anio' => $anio,
    'revision_cartola' => $revision,
    'consumo_esperado_clp' => $consumo,
];
file_put_contents(
    $root.'/database/.demo_municipal_peralillo_meta.json',
    json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "PREPARE_DEMO_MUNICIPAL_SQLITE_OK sqlite={$sqlite} socio={$socio->id} consumo={$consumo}\n";