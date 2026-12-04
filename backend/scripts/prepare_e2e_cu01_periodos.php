<?php

declare(strict_types=1);

/**
 * SQLite E2E CU-01: períodos 2026-08 (conciliada) y 2026-09 (CON-09 con reverso).
 */
$root = dirname(__DIR__);

$sqlite = $root.'/database/aportes_e2e_cu01.sqlite';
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

if (empty($_ENV['APP_KEY'])) {
    fwrite(STDERR, "APP_KEY requerido en backend/.env\n");
    exit(1);
}

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder('e2e_cu01');
$seeder->bootstrapForE2e();
$seeder->sembrarPeriodo202608Conciliada();
$meta = $seeder->sembrarCon09ConReverso();

$total = (int) Illuminate\Support\Facades\DB::table('periodos_aporte')->count();
if ($total < 2) {
    fwrite(STDERR, "Se esperaban al menos 2 períodos en E2E CU-01.\n");
    exit(1);
}

file_put_contents(
    $root.'/database/.e2e_cu01_meta.json',
    json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_CU01_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";
echo "periodos={$total}\n";