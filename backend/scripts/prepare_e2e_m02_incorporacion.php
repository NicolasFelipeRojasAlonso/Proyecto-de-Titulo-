<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m02_incorporacion_e2e.sqlite';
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

$postulante = App\Models\User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
$directorio = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();

$crear = $app->make(App\Services\Incorporacion\CrearSolicitudIncorporacionService::class);
$solicitud = $crear->ejecutar(
    $postulante,
    'Pedro Lagos Muñoz',
    '12.345.678-5',
    'Administrativo grado 12',
    'planta',
    true,
    [
        ['nombre' => 'Ana E2E', 'run' => '18.765.432-7'],
        ['nombre' => 'Luis E2E', 'run' => '16.012.345-1'],
    ],
    'e2e-m02-inc-origen',
)['solicitud'];

file_put_contents(
    $root.'/database/.e2e_m02_incorporacion_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'folio' => $solicitud->folio,
        'directorio_email' => $directorio->email,
        'directorio_password' => 'directorio123',
        'postulante_email' => $postulante->email,
        'cargas_esperadas' => 2,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

echo "E2E_M02_INCORPORACION_PREPARE_OK folio={$solicitud->folio}\n";