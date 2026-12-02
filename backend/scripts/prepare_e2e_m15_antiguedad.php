<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$snapshot = $root.'/database/m15_antiguedad_e2e.sqlite';
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$_ENV['DB_DATABASE'] = $snapshot;
$_SERVER['DB_DATABASE'] = $snapshot;
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$snapshot);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $snapshot);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(
    1,
    'directorio@peralillo.demo',
    'ADMIN_COMITE',
    App\Enums\EstadoOcupacionDirectiva::Habilitado,
    '2020-01-01 00:00:00',
);

$socio = App\Models\Socio::query()->firstOrFail();
$inicio = Illuminate\Support\Carbon::now('America/Santiago')->subDays(15)->setTime(12, 0, 0);
$folio = 'SAL-E2E-ANTIG';
$solicitud = App\Models\Solicitud::query()->create([
    'socio_id' => $socio->id,
    'folio' => $folio,
    'tipo_prestacion' => 'consulta',
    'fecha_prestacion' => $inicio->copy()->subDays(5)->toDateString(),
    'monto_solicitado' => 25000,
    'prevision' => 'FONASA',
    'estado' => App\Enums\EstadoSolicitud::Pendiente,
]);
App\Models\SolicitudHistorial::query()->create([
    'solicitud_id' => $solicitud->id,
    'user_id' => $socio->user_id,
    'accion' => 'creada',
    'detalle' => 'Fixture E2E bandeja antigüedad',
    'created_at' => $inicio,
]);

$metaPath = $root.'/database/.e2e_m15_antiguedad_meta.json';
file_put_contents($metaPath, json_encode([
    'database' => $snapshot,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'folio_salud' => $folio,
    'dias_esperados_min' => 14,
    'nivel_esperado' => 'SEGUIMIENTO',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "PREPARE_M15_ANTIGUEDAD_OK folio={$folio} sqlite={$snapshot}\n";