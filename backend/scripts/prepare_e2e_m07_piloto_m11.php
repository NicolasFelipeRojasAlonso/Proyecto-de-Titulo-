<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m07_piloto_m11_e2e.sqlite';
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
putenv('APORTES_PILOTO_PERMISOS_M11=true');
$_ENV['APORTES_PILOTO_PERMISOS_M11'] = 'true';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\Config::set('bienestar.aportes.piloto_permisos_m11', true);
Illuminate\Support\Facades\Config::set('bienestar.aportes.habilitado', true);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

Tests\Feature\Support\E2eM07PilotoM11ApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eM07PilotoM11ApplicationSeeder();
$seeder->bootstrapForE2e();
$meta = $seeder->sembrarHistorialComoAdmin();

file_put_contents(
    $root.'/database/.e2e_m07_piloto_m11_meta.json',
    json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M07_PILOTO_M11_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";
echo "piloto_m11=".($meta['piloto_m11'] ? 'true' : 'false')."\n";