<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m14_configuracion_e2e.sqlite';
if (file_exists($sqlite)) {
    unlink($sqlite);
}
touch($sqlite);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$_ENV['DB_DATABASE'] = $sqlite;
$_SERVER['DB_DATABASE'] = $sqlite;
putenv('DB_DATABASE='.$sqlite);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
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

file_put_contents(
    $root.'/database/.e2e_m14_configuracion_meta.json',
    json_encode([
        'sqlite' => $sqlite,
        'directorio_email' => 'directorio@peralillo.demo',
        'directorio_password' => 'directorio123',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M14_CONFIGURACION_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";