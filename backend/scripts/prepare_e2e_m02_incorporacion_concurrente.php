<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m02_incorporacion_concurrente_e2e.sqlite';
@unlink($sqlite);
putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
putenv('APP_ENV=local');
chdir($root);
passthru('php artisan migrate:fresh --force', $code);
if ($code !== 0) {
    exit($code);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
$dirA = Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
$dirB = Tests\Support\M11EscenarioSynth::ocuparCupo(2, 'directorio2@peralillo.demo', 'ADMIN_COMITE')['user'];
$dirB->forceFill(['password' => Illuminate\Support\Facades\Hash::make('directorio123')])->save();
$postulante = App\Models\User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();

$crear = $app->make(App\Services\Incorporacion\CrearSolicitudIncorporacionService::class);
$solicitud = $crear->ejecutar(
    $postulante,
    'Pedro Lagos Muñoz',
    '12.345.678-5',
    'Administrativo grado 12',
    'planta',
    true,
    [['nombre' => 'Ana Conc', 'run' => '18.765.432-7']],
    'e2e-inc10-pendiente',
)['solicitud'];

file_put_contents($root.'/database/.e2e_m02_incorporacion_concurrente_meta.json', json_encode([
    'sqlite' => $sqlite,
    'folio' => $solicitud->folio,
    'directorio_a_email' => $dirA->email,
    'directorio_b_email' => $dirB->email,
    'directorio_password' => 'directorio123',
    'directorio2_password' => 'directorio123',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
copy($sqlite, $root.'/database/database.sqlite');
echo "E2E_M02_INC10_PREPARE_OK folio={$solicitud->folio}\n";