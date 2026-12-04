<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m14_configuracion_e2e.sqlite';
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
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
Tests\Support\M11EscenarioSynth::evidenciaActoPolitica(100);

copy($snapshot, $target);

file_put_contents(
    $root.'/database/.e2e_m14_configuracion_meta.json',
    json_encode([
        'sqlite' => $target,
        'snapshot' => $snapshot,
        'directorio_email' => 'directorio@peralillo.demo',
        'directorio_password' => 'directorio123',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M14_CONFIGURACION_PREPARE_OK\n";
echo "database.sqlite={$target}\n";